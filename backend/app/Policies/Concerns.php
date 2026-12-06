<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared checks for tenant-owned resources. Policies repeat the tenant check
 * that the global scope already applies (defence in depth).
 */
trait Concerns
{
    protected function sameCompany(User $user, Model $model): bool
    {
        return $user->company_id !== null
            && (int) $model->getAttribute('company_id') === $user->company_id;
    }

    protected function allows(User $user, \App\Enums\Permission $permission): bool
    {
        return $user->company_id !== null && $user->hasPermissionTo($permission->value);
    }
}
