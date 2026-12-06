<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\AssignmentStatus;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\TripAssignment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\FleetEligibilityService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\LicenseCategories;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Assigns drivers and vehicles to trips.
 *
 * Concurrency: the vehicle and driver rows are locked (always in the same
 * order: vehicle, then driver) for the whole check-and-assign transaction,
 * so two dispatchers cannot both assign the same resource to overlapping
 * trips. The second transaction waits, then sees the first assignment and
 * fails the overlap check.
 */
final class AssignmentService
{
    public function __construct(
        private readonly FleetEligibilityService $eligibility,
        private readonly TripStateMachine $states,
        private readonly ResourceStatusSync $sync,
        private readonly NotificationDispatcher $notify,
    ) {
    }

    /**
     * Every reason the pair cannot take this trip (empty = assignable).
     *
     * @return array{vehicle: list<string>, driver: list<string>}
     */
    public function evaluate(Trip $trip, ?Driver $driver, ?Vehicle $vehicle): array
    {
        $result = ['vehicle' => [], 'driver' => []];

        if ($vehicle !== null) {
            $result['vehicle'] = $this->eligibility->vehicleAssignmentBlockers($vehicle);

            if ((float) $trip->cargo_weight_kg > (float) $vehicle->capacity_kg) {
                $result['vehicle'][] = sprintf('Capacity %s kg is below the cargo weight of %s kg', number_format((float) $vehicle->capacity_kg), number_format((float) $trip->cargo_weight_kg));
            }

            foreach ($this->overlapping($trip, 'vehicle_id', $vehicle->id) as $other) {
                $result['vehicle'][] = "Already booked on {$other->reference} ({$other->planned_departure_at?->format('d M H:i')}–{$other->expected_arrival_at?->format('H:i')})";
            }
        }

        if ($driver !== null) {
            $result['driver'] = $this->eligibility->driverAssignmentBlockers($driver);

            if ($trip->expected_arrival_at && $driver->license_expiry && $driver->license_expiry->endOfDay()->lt($trip->expected_arrival_at)) {
                $result['driver'][] = 'Driving licence expires before the trip ends';
            }

            foreach ($this->overlapping($trip, 'driver_id', $driver->id) as $other) {
                $result['driver'][] = "Already booked on {$other->reference} ({$other->planned_departure_at?->format('d M H:i')}–{$other->expected_arrival_at?->format('H:i')})";
            }
        }

        if ($driver !== null && $vehicle !== null) {
            $required = $vehicle->category?->license_category;
            if (! LicenseCategories::covers($driver->license_categories ?? [], $required)) {
                $result['driver'][] = "Licence category {$required} is required for this vehicle";
            }
        }

        $result['vehicle'] = array_values(array_unique($result['vehicle']));
        $result['driver'] = array_values(array_unique($result['driver']));

        return $result;
    }

    public function assign(Trip $trip, Driver $driver, Vehicle $vehicle, User $by): Trip
    {
        return DB::transaction(function () use ($trip, $driver, $vehicle, $by) {
            /** @var Trip $trip */
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::query()->with('category')->lockForUpdate()->findOrFail($vehicle->id);
            /** @var Driver $driver */
            $driver = Driver::query()->lockForUpdate()->findOrFail($driver->id);

            if (! in_array($trip->status, [TripStatus::Scheduled, TripStatus::Assigned, TripStatus::Accepted, TripStatus::Rejected], true)) {
                throw new BusinessRuleException('Only scheduled trips that have not started can be assigned.', 'TRIP_NOT_ASSIGNABLE');
            }

            if ($trip->planned_departure_at === null || $trip->expected_arrival_at === null) {
                throw new BusinessRuleException('Set the departure and arrival times before assigning.', 'TRIP_NOT_SCHEDULED');
            }

            if ($trip->driver_id === $driver->id && $trip->vehicle_id === $vehicle->id && in_array($trip->status, [TripStatus::Assigned, TripStatus::Accepted], true)) {
                throw new BusinessRuleException('This driver and vehicle are already assigned.', 'ALREADY_ASSIGNED');
            }

            $evaluation = $this->evaluate($trip, $driver, $vehicle);
            if ($evaluation['vehicle'] !== [] || $evaluation['driver'] !== []) {
                throw new BusinessRuleException('The selected driver or vehicle cannot take this trip.', 'ASSIGNMENT_BLOCKED', array_filter([
                    'vehicle_id' => $evaluation['vehicle'],
                    'driver_id' => $evaluation['driver'],
                ]));
            }

            $previousDriver = $trip->driver_id && $trip->driver_id !== $driver->id ? Driver::query()->lockForUpdate()->find($trip->driver_id) : null;
            $previousVehicle = $trip->vehicle_id && $trip->vehicle_id !== $vehicle->id ? Vehicle::query()->lockForUpdate()->find($trip->vehicle_id) : null;

            $this->closeOpenAssignments($trip, AssignmentStatus::Superseded);

            $assignment = new TripAssignment(['trip_id' => $trip->id, 'driver_id' => $driver->id, 'vehicle_id' => $vehicle->id, 'assigned_by' => $by->id]);
            $assignment->company_id = $trip->company_id;
            $assignment->status = AssignmentStatus::Pending;
            $assignment->save();

            $trip->driver_id = $driver->id;
            $trip->vehicle_id = $vehicle->id;
            $trip->status_reason = null;
            $this->states->transition($trip, TripStatus::Assigned, $by, null, ['driver_id' => $driver->id, 'vehicle_id' => $vehicle->id]);

            $this->sync->vehicle($vehicle);
            $this->sync->driver($driver);
            $this->sync->vehicle($previousVehicle);
            $this->sync->driver($previousDriver);

            if ($driver->user) {
                $this->notify->send(
                    NotificationEvent::TripAssigned, $trip->company_id,
                    "New trip {$trip->reference}",
                    "You have been assigned {$trip->reference}: {$trip->origin_address} → {$trip->destination_address}, departing {$trip->planned_departure_at->format('D d M H:i')}. Please accept or reject.",
                    "/driver/trips/{$trip->id}", users: [$driver->user], data: ['trip_id' => $trip->id],
                );
            }

            return $trip;
        });
    }

    /** Remove the driver/vehicle before departure; the trip returns to SCHEDULED. */
    public function unassign(Trip $trip, User $by, ?string $reason = null): Trip
    {
        return DB::transaction(function () use ($trip, $by, $reason) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);

            if (! in_array($trip->status, [TripStatus::Assigned, TripStatus::Accepted, TripStatus::Rejected], true)) {
                throw new BusinessRuleException('Only trips that have not started can be unassigned.', 'TRIP_NOT_ASSIGNABLE');
            }

            [$driver, $vehicle] = [$trip->driver, $trip->vehicle];
            $this->closeOpenAssignments($trip, AssignmentStatus::Cancelled);
            $trip->driver_id = null;
            $trip->vehicle_id = null;
            $this->states->transition($trip, TripStatus::Scheduled, $by, $reason ?? 'Unassigned');

            $this->sync->vehicle($vehicle);
            $this->sync->driver($driver);

            return $trip;
        });
    }

    /** Driver accepts or rejects their pending assignment. */
    public function respond(Trip $trip, User $driverUser, bool $accept, ?string $note = null): Trip
    {
        return DB::transaction(function () use ($trip, $driverUser, $accept, $note) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $assignment = TripAssignment::query()->where('trip_id', $trip->id)->where('status', AssignmentStatus::Pending->value)->lockForUpdate()->latest('id')->first();

            if ($trip->status !== TripStatus::Assigned || $assignment === null || $assignment->driver->user_id !== $driverUser->id) {
                throw new BusinessRuleException('There is no pending assignment for you on this trip.', 'NO_PENDING_ASSIGNMENT');
            }

            if (! $accept && blank($note)) {
                throw new BusinessRuleException('Please give a reason for rejecting the trip.', 'REASON_REQUIRED', ['reason' => ['Required.']]);
            }

            $assignment->status = $accept ? AssignmentStatus::Accepted : AssignmentStatus::Rejected;
            $assignment->responded_at = now();
            $assignment->response_note = $note;
            $assignment->save();

            [$driver, $vehicle] = [$trip->driver, $trip->vehicle];

            if ($accept) {
                $this->states->transition($trip, TripStatus::Accepted, $driverUser, $note);
            } else {
                $trip->driver_id = null;
                $trip->vehicle_id = null;
                $this->states->transition($trip, TripStatus::Rejected, $driverUser, $note);
                $this->sync->vehicle($vehicle);
                $this->sync->driver($driver);
            }

            $this->notify->send(
                $accept ? NotificationEvent::AssignmentAccepted : NotificationEvent::AssignmentRejected,
                $trip->company_id,
                "{$driver->full_name} ".($accept ? 'accepted' : 'rejected')." {$trip->reference}",
                $accept ? "{$trip->reference} is confirmed for {$trip->planned_departure_at?->format('D d M H:i')}." : "Reason: {$note}. The trip needs a new driver.",
                "/app/trips/{$trip->id}",
                users: array_filter([$assignment->assigner]),
                permissions: [Permission::TripsAssign->value],
                severity: $accept ? 'info' : 'warning',
            );

            return $trip;
        });
    }

    /**
     * Candidate vehicles and drivers for a trip, each with its blockers.
     *
     * @return array{vehicles: Collection<int, array{vehicle: Vehicle, blockers: list<string>}>, drivers: Collection<int, array{driver: Driver, blockers: list<string>}>}
     */
    public function availability(Trip $trip, ?Vehicle $forVehicle = null): array
    {
        $vehicles = Vehicle::query()->with(['category', 'documents'])->whereNotIn('status', ['INACTIVE'])->orderBy('registration_number')->get()
            ->map(fn (Vehicle $v) => ['vehicle' => $v, 'blockers' => $this->evaluate($trip, null, $v)['vehicle']])
            ->sortBy(fn ($row) => count($row['blockers']))->values();

        $forVehicle?->loadMissing('category');
        $drivers = Driver::query()->with('documents')->whereNotNull('approved_at')->orderBy('full_name')->get()
            ->map(fn (Driver $d) => ['driver' => $d, 'blockers' => $this->evaluate($trip, $d, $forVehicle)['driver']])
            ->sortBy(fn ($row) => count($row['blockers']))->values();

        return ['vehicles' => $vehicles, 'drivers' => $drivers];
    }

    /** @return Collection<int, Trip> */
    private function overlapping(Trip $trip, string $column, int $id): Collection
    {
        if ($trip->planned_departure_at === null || $trip->expected_arrival_at === null) {
            return collect();
        }

        return Trip::query()
            ->where($column, $id)
            ->whereKeyNot($trip->id)
            ->whereIn('status', TripStatus::occupyingValues())
            ->where('planned_departure_at', '<', $trip->expected_arrival_at)
            ->get()
            // Running trips occupy their resources until they actually finish.
            ->filter(fn (Trip $other) => ($other->occupiedUntil() ?? $other->planned_departure_at)->gt($trip->planned_departure_at))
            ->values();
    }

    private function closeOpenAssignments(Trip $trip, AssignmentStatus $as): void
    {
        TripAssignment::query()
            ->where('trip_id', $trip->id)
            ->whereIn('status', [AssignmentStatus::Pending->value, AssignmentStatus::Accepted->value])
            ->update(['status' => $as->value, 'updated_at' => now()]);
    }
}
