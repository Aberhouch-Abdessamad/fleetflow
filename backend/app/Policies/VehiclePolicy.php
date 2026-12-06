<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

class VehiclePolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::VehiclesView) || $this->allows($user, Permission::MaintenancePortalAccess);
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $this->sameCompany($user, $vehicle) && ($this->viewAny($user) || $this->drivesVehicle($user, $vehicle));
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::VehiclesManage);
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $this->sameCompany($user, $vehicle) && $this->allows($user, Permission::VehiclesManage);
    }

    public function delete(User $user, Vehicle $vehicle): bool
    {
        return $this->update($user, $vehicle);
    }

    public function manageDocuments(User $user, Vehicle $vehicle): bool
    {
        return $this->sameCompany($user, $vehicle) && $this->allows($user, Permission::VehicleDocumentsManage);
    }

    /** A driver may see the vehicle of a trip assigned to them. */
    private function drivesVehicle(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermissionTo(Permission::DriverPortalAccess->value)
            && DB::table('trips')
                ->join('drivers', 'drivers.id', '=', 'trips.driver_id')
                ->where('drivers.user_id', $user->id)
                ->where('trips.vehicle_id', $vehicle->id)
                ->whereIn('trips.status', ['ASSIGNED', 'ACCEPTED', 'IN_PROGRESS', 'DELAYED'])
                ->exists();
    }
}
