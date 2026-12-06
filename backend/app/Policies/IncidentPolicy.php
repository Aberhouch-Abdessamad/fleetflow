<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Incident;
use App\Models\User;

class IncidentPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::TripsView) || $this->allows($user, Permission::VehiclesView);
    }

    public function view(User $user, Incident $incident): bool
    {
        return $this->sameCompany($user, $incident) && ($this->viewAny($user) || $incident->reported_by === $user->id);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::DriverIncidentsReport) || $this->allows($user, Permission::TripsManage) || $this->allows($user, Permission::VehiclesManage);
    }

    public function manage(User $user, Incident $incident): bool
    {
        return $this->sameCompany($user, $incident) && ($this->allows($user, Permission::TripsAssign) || $this->allows($user, Permission::VehiclesManage));
    }

    public function update(User $user, Incident $incident): bool
    {
        return false;
    }
}
