<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MaintenanceRequest;
use App\Models\User;

class MaintenanceRequestPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::MaintenanceView);
    }

    public function view(User $user, MaintenanceRequest $request): bool
    {
        return $this->sameCompany($user, $request) && ($this->viewAny($user) || $request->requested_by === $user->id);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::MaintenanceRequest);
    }

    public function manage(User $user, MaintenanceRequest $request): bool
    {
        return $this->sameCompany($user, $request) && $this->allows($user, Permission::MaintenanceManage);
    }
}
