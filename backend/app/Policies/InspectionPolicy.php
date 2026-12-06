<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Inspection;
use App\Models\User;

class InspectionPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::InspectionsView) || $this->allows($user, Permission::MaintenanceView);
    }

    public function view(User $user, Inspection $inspection): bool
    {
        return $this->sameCompany($user, $inspection) && ($this->viewAny($user) || $inspection->performed_by === $user->id);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::InspectionsManage) || $this->allows($user, Permission::DriverInspectionsPerform);
    }

    public function review(User $user, Inspection $inspection): bool
    {
        return $this->sameCompany($user, $inspection) && $this->allows($user, Permission::InspectionsManage);
    }

    /** Photos are evidence: they are never edited or removed. */
    public function update(User $user, Inspection $inspection): bool
    {
        return false;
    }
}
