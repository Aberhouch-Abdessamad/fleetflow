<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\DriverStatus;
use App\Enums\TripStatus;
use App\Enums\VehicleStatus;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\DriverService;
use App\Services\FleetEligibilityService;
use App\Services\VehicleService;

/**
 * Derives a vehicle's / driver's operational status from their trips, so
 * statuses always reflect actual assignments:
 *   running trip → ON_TRIP / ON_DUTY, upcoming trip → ASSIGNED, none → AVAILABLE.
 * Statuses set for other reasons (maintenance, out of service, leave,
 * suspension, inactive) are never overwritten here.
 */
final class ResourceStatusSync
{
    public function __construct(
        private readonly VehicleService $vehicles,
        private readonly DriverService $drivers,
        private readonly FleetEligibilityService $eligibility,
    ) {
    }

    public function vehicle(?Vehicle $vehicle): void
    {
        if ($vehicle === null || ! in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Assigned, VehicleStatus::OnTrip], true)) {
            return;
        }

        $statuses = $this->activeStatuses('vehicle_id', $vehicle->id);
        $target = match (true) {
            $statuses->contains(fn ($s) => in_array($s, [TripStatus::InProgress->value, TripStatus::Delayed->value], true)) => VehicleStatus::OnTrip,
            $statuses->isNotEmpty() => VehicleStatus::Assigned,
            default => VehicleStatus::Available,
        };

        // Once off the road, a vehicle with unresolved safety defects stays out of service.
        if ($target !== VehicleStatus::OnTrip && $this->eligibility->openDefects($vehicle) !== []) {
            $target = VehicleStatus::OutOfService;
        }

        $this->vehicles->setOperationalStatus($vehicle, $target, 'Trip assignments changed');
    }

    public function driver(?Driver $driver): void
    {
        if ($driver === null || ! in_array($driver->status, [DriverStatus::Available, DriverStatus::Assigned, DriverStatus::OnDuty], true)) {
            return;
        }

        $statuses = $this->activeStatuses('driver_id', $driver->id);
        $target = match (true) {
            $statuses->contains(fn ($s) => in_array($s, [TripStatus::InProgress->value, TripStatus::Delayed->value], true)) => DriverStatus::OnDuty,
            $statuses->isNotEmpty() => DriverStatus::Assigned,
            default => DriverStatus::Available,
        };

        $this->drivers->setOperationalStatus($driver, $target, 'Trip assignments changed');
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function activeStatuses(string $column, int $id)
    {
        return Trip::query()->where($column, $id)->whereIn('status', TripStatus::occupyingValues())->pluck('status')->map(fn ($s) => $s instanceof TripStatus ? $s->value : $s);
    }
}
