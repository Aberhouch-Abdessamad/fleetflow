<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CompanyRegisteredNotification;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class CompanyRegistrationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyProfileService $profiles,
    ) {
    }

    /**
     * Register a company together with its first administrator account.
     * The company stays PENDING until a Super Admin approves it.
     *
     * @param  array<string, mixed>  $company
     * @param  array{name: string, email: string, phone?: ?string, password: string}  $admin
     * @return array{company: Company, user: User}
     */
    public function register(array $company, array $admin, ?UploadedFile $logo = null): array
    {
        $result = DB::transaction(function () use ($company, $admin) {
            $model = new Company($company);
            $model->email = Str::lower($company['email']);
            $model->slug = $this->uniqueSlug($company['name']);
            $model->status = CompanyStatus::Pending;
            $model->submitted_at = now();
            $model->save();

            $user = new User([
                'name' => $admin['name'],
                'email' => Str::lower($admin['email']),
                'phone' => $admin['phone'] ?? null,
                'password' => $admin['password'],
                'job_title' => 'Company Administrator',
            ]);
            $user->company_id = $model->id;
            $user->status = UserStatus::Pending;
            $user->save();
            $user->assignRole(Role::CompanyAdmin->value);

            $this->audit->log('company.registered', $model, new: [
                'name' => $model->name,
                'registration_number' => $model->registration_number,
                'email' => $model->email,
            ], actor: $user);

            return ['company' => $model, 'user' => $user];
        });

        if ($logo !== null) {
            $this->profiles->storeLogo($result['company'], $logo, $result['user']);
        }

        // Registration is complete: put the company in the platform review queue
        // and notify every Super Admin right away.
        Notification::send(
            User::role(Role::SuperAdmin->value)
                ->whereNull('company_id')
                ->where('status', UserStatus::Active->value)
                ->get(),
            new CompanyRegisteredNotification($result['company']),
        );

        return $result;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;
        $i = 2;

        while (Company::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
