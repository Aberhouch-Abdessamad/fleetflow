<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = Str::lower((string) config('fleetflow.super_admin.email'));

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->info("Super Admin {$email} already exists — skipped.");

            return;
        }

        $password = config('fleetflow.super_admin.password') ?: Str::password(16);

        $user = new User([
            'name' => config('fleetflow.super_admin.name'),
            'email' => $email,
            'password' => $password,
            'job_title' => 'Platform Administrator',
        ]);
        $user->company_id = null;
        $user->status = UserStatus::Active;
        $user->save();
        $user->assignRole(Role::SuperAdmin->value);

        $this->command?->warn("Super Admin created: {$email}");

        if (! config('fleetflow.super_admin.password')) {
            $this->command?->warn("Generated password: {$password}  (change it after the first sign-in)");
        }
    }
}
