<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::DepartmentsView);
    }

    public function view(User $user, Department $department): bool
    {
        return $this->sameCompany($user, $department) && $this->allows($user, Permission::DepartmentsView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::DepartmentsManage);
    }

    public function update(User $user, Department $department): bool
    {
        return $this->sameCompany($user, $department) && $this->allows($user, Permission::DepartmentsManage);
    }

    public function delete(User $user, Department $department): bool
    {
        return $this->update($user, $department);
    }
}
