<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UserPolicy
{
    use Concerns;

    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, Permission::UsersView);
    }

    public function view(User $actor, User $user): bool
    {
        return $this->sameCompany($actor, $user)
            && ($actor->is($user) || $this->allows($actor, Permission::UsersView));
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, Permission::UsersCreate);
    }

    public function update(User $actor, User $user): bool
    {
        return $this->sameCompany($actor, $user) && $this->allows($actor, Permission::UsersUpdate);
    }

    public function deactivate(User $actor, User $user): bool
    {
        return $this->sameCompany($actor, $user) && $this->allows($actor, Permission::UsersDeactivate);
    }

    public function activate(User $actor, User $user): bool
    {
        return $this->deactivate($actor, $user);
    }

    public function assignRoles(User $actor, User $user): bool
    {
        return $this->sameCompany($actor, $user) && $this->allows($actor, Permission::UsersAssignRoles);
    }

    public function resetPassword(User $actor, User $user): bool
    {
        return $this->sameCompany($actor, $user) && $this->allows($actor, Permission::UsersResetPassword);
    }
}
