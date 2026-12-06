<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CompanyProfileService
{
    /** Fields a company admin may edit. Legal identifiers are changed only through the platform. */
    public const EDITABLE = ['name', 'phone', 'country', 'city', 'address', 'contact_person_name', 'contact_person_phone'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $data */
    public function update(Company $company, array $data): Company
    {
        $original = $company->getAttributes();
        $company->fill(array_intersect_key($data, array_flip(self::EDITABLE)));
        $company->save();

        $this->audit->logChanges('company.profile_updated', $company, $original);

        return $company;
    }

    public function storeLogo(Company $company, UploadedFile $file, ?User $actor = null): Company
    {
        $disk = Storage::disk('local');
        $previous = $company->logo_path;

        $extension = $file->guessExtension() ?: 'png';
        $path = $file->storeAs("companies/{$company->id}/branding", 'logo-'.Str::random(12).'.'.$extension, 'local');

        $company->logo_path = $path;
        $company->save();

        if ($previous && $previous !== $path) {
            $disk->delete($previous);
        }

        $this->audit->log('company.logo_updated', $company, actor: $actor);

        return $company;
    }
}
