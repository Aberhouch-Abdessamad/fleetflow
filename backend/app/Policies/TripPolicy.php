<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Trip;
use App\Models\User;

class TripPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::TripsView);
    }

    public function view(User $user, Trip $trip): bool
    {
        return $this->sameCompany($user, $trip) && ($this->viewAny($user) || $this->isDriverOf($user, $trip));
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::TripsManage);
    }

    public function update(User $user, Trip $trip): bool
    {
        return $this->sameCompany($user, $trip) && $this->allows($user, Permission::TripsManage);
    }

    public function assign(User $user, Trip $trip): bool
    {
        return $this->sameCompany($user, $trip) && $this->allows($user, Permission::TripsAssign);
    }

    public function cancel(User $user, Trip $trip): bool
    {
        return $this->sameCompany($user, $trip) && $this->allows($user, Permission::TripsCancel);
    }

    /** Driver actions on their own trip (respond, start, deliveries, finish…). */
    public function execute(User $user, Trip $trip): bool
    {
        return $this->sameCompany($user, $trip)
            && $user->hasPermissionTo(Permission::DriverTripsExecute->value)
            && $this->isDriverOf($user, $trip);
    }

    public function respond(User $user, Trip $trip): bool
    {
        return $this->sameCompany($user, $trip)
            && $user->hasPermissionTo(Permission::DriverTripsRespond->value)
            && $this->isDriverOf($user, $trip);
    }

    private function isDriverOf(User $user, Trip $trip): bool
    {
        if ($trip->driver_id !== null && $trip->driver?->user_id === $user->id) {
            return true;
        }

        // A driver who was offered the trip (e.g. rejected it) may still see it.
        return $trip->assignments()->whereHas('driver', fn ($q) => $q->where('user_id', $user->id))->exists();
    }
}
