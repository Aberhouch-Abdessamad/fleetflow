<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    // Platform -------------------------------------------------------------

    public function platformViewAny(User $user): bool
    {
        return $user->isSuperAdmin() && $user->hasPermissionTo(Permission::PlatformCompaniesView->value);
    }

    public function platformView(User $user, Company $company): bool
    {
        return $this->platformViewAny($user);
    }

    public function review(User $user, Company $company): bool
    {
        return $user->isSuperAdmin() && $user->hasPermissionTo(Permission::PlatformCompaniesReview->value);
    }

    public function suspend(User $user, Company $company): bool
    {
        return $user->isSuperAdmin() && $user->hasPermissionTo(Permission::PlatformCompaniesSuspend->value);
    }

    // Tenant ---------------------------------------------------------------

    public function view(User $user, Company $company): bool
    {
        return $user->company_id === $company->id
            && $user->hasPermissionTo(Permission::CompanyProfileView->value);
    }

    public function update(User $user, Company $company): bool
    {
        return $user->company_id === $company->id
            && $user->hasPermissionTo(Permission::CompanyProfileUpdate->value);
    }

    public function viewSettings(User $user, Company $company): bool
    {
        return $user->company_id === $company->id
            && $user->hasPermissionTo(Permission::CompanySettingsView->value);
    }

    public function updateSettings(User $user, Company $company): bool
    {
        return $user->company_id === $company->id
            && $user->hasPermissionTo(Permission::CompanySettingsUpdate->value);
    }
}
