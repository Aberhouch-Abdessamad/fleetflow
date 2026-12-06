<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\VehicleCategory;

class VehicleCategoryPolicy
{
    use Concerns;

    /** Categories are reference data: anyone in the company may read them. */
    public function viewAny(User $user): bool
    {
        return $user->company_id !== null;
    }

    public function view(User $user, VehicleCategory $category): bool
    {
        return $this->sameCompany($user, $category);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::VehicleCategoriesManage);
    }

    public function update(User $user, VehicleCategory $category): bool
    {
        return $this->sameCompany($user, $category) && $this->allows($user, Permission::VehicleCategoriesManage);
    }

    public function delete(User $user, VehicleCategory $category): bool
    {
        return $this->update($user, $category);
    }
}
