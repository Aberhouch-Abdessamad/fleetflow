<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BranchesView);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->sameCompany($user, $branch) && $this->allows($user, Permission::BranchesView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BranchesManage);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $this->sameCompany($user, $branch) && $this->allows($user, Permission::BranchesManage);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $this->update($user, $branch);
    }
}
