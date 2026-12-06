<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\AssignmentStatus;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySequence;
use App\Models\CompanySetting;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Trip;
use App\Models\TripAssignment;
use App\Models\TripStop;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Trip planning: route, schedule, cargo and linked orders. Execution
 * (start, deliveries, completion) lives in TripExecutionService.
 */
final class TripService
{
    public function __construct(
        private readonly TripStateMachine $states,
        private readonly OrderService $orders,
        private readonly AssignmentService $assignments,
        private readonly ResourceStatusSync $sync,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $orderIds
     */
    public function create(array $data, array $orderIds, bool $schedule, User $by): Trip
    {
        return DB::transaction(function () use ($data, $orderIds, $schedule, $by) {
            $trip = new Trip($data);
            $trip->reference = CompanySequence::nextReference('trip', 'TRP');
            $trip->status = TripStatus::Draft;
            $trip->created_by = $by->id;
            $trip->save();
            $this->states->created($trip, $by);

            if ($orderIds !== []) {
                $this->linkOrders($trip, $orderIds, $by);
            }

            if ($schedule) {
                $this->schedule($trip, $by);
            }

            $this->audit->log('trip.created', $trip, new: ['reference' => $trip->reference], actor: $by);

            return $trip->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Trip $trip, array $data, User $by): Trip
    {
        return DB::transaction(function () use ($trip, $data, $by) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $this->assertEditable($trip);

            $original = $trip->getAttributes();
            $trip->fill($data);

            if ($trip->status !== TripStatus::Draft) {
                $this->assertSchedule($trip);
            }

            // Re-check the current assignment against the new schedule / cargo.
            if ($trip->driver_id && $trip->vehicle_id && $trip->isDirty(['planned_departure_at', 'expected_arrival_at', 'cargo_weight_kg'])) {
                $eval = $this->assignments->evaluate($trip, $trip->driver, $trip->vehicle);
                $conflicts = [...$eval['vehicle'], ...$eval['driver']];
                $conflicts = array_values(array_filter($conflicts, fn ($c) => ! str_contains($c, 'not available')));
                if ($conflicts !== []) {
                    throw new BusinessRuleException('The new schedule or cargo conflicts with the current assignment. Unassign first or choose another time.', 'ASSIGNMENT_CONFLICT', ['planned_departure_at' => $conflicts]);
                }
            }

            $trip->save();
            $this->audit->logChanges('trip.updated', $trip, $original, ['actor_id' => $by->id]);

            return $trip;
        });
    }

    public function schedule(Trip $trip, User $by): Trip
    {
        $this->assertSchedule($trip);

        return $this->states->transition($trip, TripStatus::Scheduled, $by);
    }

    /** @param  list<int>  $orderIds */
    public function linkOrders(Trip $trip, array $orderIds, User $by): Trip
    {
        return DB::transaction(function () use ($trip, $orderIds, $by) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $this->assertEditable($trip);
            $allowSplit = (bool) CompanySetting::query()->value('allow_order_split');

            $orders = Order::query()->whereIn('id', $orderIds)->lockForUpdate()->get();
            if ($orders->count() !== count(array_unique($orderIds))) {
                throw new BusinessRuleException('Some orders could not be found.', 'ORDER_NOT_FOUND', ['order_ids' => ['Unknown order.']]);
            }

            $sequence = (int) $trip->stops()->max('sequence');

            foreach ($orders as $order) {
                if ($trip->orders()->whereKey($order->id)->exists()) {
                    continue;
                }

                $allowed = $allowSplit ? [OrderStatus::Confirmed, OrderStatus::Assigned] : [OrderStatus::Confirmed];
                if (! in_array($order->status, $allowed, true)) {
                    throw new BusinessRuleException("{$order->reference} must be confirmed before it can be planned.", 'ORDER_NOT_PLANNABLE', ['order_ids' => ["{$order->reference} is {$order->status->value}."]]);
                }

                if (! $allowSplit) {
                    $other = $order->trips()->whereIn('trips.status', [...TripStatus::occupyingValues(), 'DRAFT', 'SCHEDULED', 'REJECTED'])->first();
                    if ($other) {
                        throw new BusinessRuleException("{$order->reference} is already planned on {$other->reference}.", 'ORDER_ALREADY_PLANNED', ['order_ids' => ["{$order->reference} is on {$other->reference}."]]);
                    }
                }

                $trip->orders()->attach($order->id, ['company_id' => $trip->company_id, 'sequence' => ++$sequence]);

                $stop = new TripStop([
                    'trip_id' => $trip->id, 'order_id' => $order->id, 'sequence' => $sequence, 'type' => 'DELIVERY',
                    'address' => $order->delivery_address, 'latitude' => $order->delivery_latitude, 'longitude' => $order->delivery_longitude,
                    'contact_name' => $order->delivery_contact_name, 'contact_phone' => $order->delivery_contact_phone,
                ]);
                $stop->company_id = $trip->company_id;
                $stop->status = StopStatus::Pending;
                $stop->save();

                $delivery = new Delivery(['trip_id' => $trip->id, 'order_id' => $order->id, 'trip_stop_id' => $stop->id]);
                $delivery->company_id = $trip->company_id;
                $delivery->status = DeliveryStatus::Pending;
                $delivery->save();

                if ($order->status === OrderStatus::Confirmed) {
                    $this->orders->transition($order, OrderStatus::Assigned, $by, "Planned on {$trip->reference}");
                }
            }

            $this->recalculateCargo($trip);

            return $trip;
        });
    }

    public function unlinkOrder(Trip $trip, Order $order, User $by): Trip
    {
        return DB::transaction(function () use ($trip, $order, $by) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $this->assertEditable($trip);

            if (! $trip->orders()->whereKey($order->id)->exists()) {
                throw new BusinessRuleException('This order is not on the trip.', 'ORDER_NOT_ON_TRIP');
            }

            $this->detach($trip, $order, $by);
            $this->recalculateCargo($trip);

            return $trip;
        });
    }

    /** @param  list<int>  $stopIds  in the new order */
    public function reorderStops(Trip $trip, array $stopIds): Trip
    {
        $this->assertEditable($trip);
        $current = $trip->stops()->pluck('id')->all();
        sort($current);
        $given = $stopIds;
        sort($given);

        if ($current !== $given) {
            throw new BusinessRuleException('Provide every stop of the trip exactly once.', 'INVALID_STOP_ORDER', ['stop_ids' => ['Invalid stop list.']]);
        }

        DB::transaction(function () use ($trip, $stopIds) {
            foreach ($stopIds as $i => $id) {
                TripStop::query()->whereKey($id)->update(['sequence' => $i + 1]);
                $orderId = TripStop::query()->whereKey($id)->value('order_id');
                if ($orderId) {
                    DB::table('trip_orders')->where('trip_id', $trip->id)->where('order_id', $orderId)->update(['sequence' => $i + 1]);
                }
            }
        });

        return $trip;
    }

    public function cancel(Trip $trip, User $by, string $reason): Trip
    {
        return DB::transaction(function () use ($trip, $by, $reason) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);

            if ($trip->status->isRunning()) {
                throw new BusinessRuleException('A trip under way cannot be cancelled. Mark it as failed instead.', 'TRIP_RUNNING');
            }

            [$driver, $vehicle] = [$trip->driver, $trip->vehicle];

            TripAssignment::query()->where('trip_id', $trip->id)
                ->whereIn('status', [AssignmentStatus::Pending->value, AssignmentStatus::Accepted->value])
                ->update(['status' => AssignmentStatus::Cancelled->value, 'updated_at' => now()]);

            $this->states->transition($trip, TripStatus::Cancelled, $by, $reason);

            foreach ($trip->orders()->get() as $order) {
                $this->detach($trip, $order, $by, keepLink: true);
            }

            $this->sync->vehicle($vehicle);
            $this->sync->driver($driver);

            return $trip;
        });
    }

    /** Free an order from a trip that will not carry it. */
    private function detach(Trip $trip, Order $order, User $by, bool $keepLink = false): void
    {
        Delivery::query()->where('trip_id', $trip->id)->where('order_id', $order->id)->where('status', DeliveryStatus::Pending->value)->delete();
        TripStop::query()->where('trip_id', $trip->id)->where('order_id', $order->id)->where('status', StopStatus::Pending->value)->delete();
        if (! $keepLink) {
            $trip->orders()->detach($order->id);
        }

        $stillPlanned = $order->trips()
            ->whereKeyNot($trip->id)
            ->whereIn('trips.status', [...TripStatus::occupyingValues(), 'DRAFT', 'SCHEDULED', 'REJECTED'])
            ->exists();

        if ($order->status === OrderStatus::Assigned && ! $stillPlanned) {
            $this->orders->transition($order, OrderStatus::Confirmed, $by, "Removed from {$trip->reference}");
        }
    }

    private function recalculateCargo(Trip $trip): void
    {
        $sum = (float) $trip->orders()->sum('orders.cargo_weight_kg');
        if ($sum > 0) {
            $trip->cargo_weight_kg = $sum;
            $trip->save();
        }

        // The assigned vehicle must still be able to carry the load.
        if ($trip->vehicle_id && (float) $trip->cargo_weight_kg > (float) $trip->vehicle->capacity_kg) {
            throw new BusinessRuleException("The assigned vehicle cannot carry {$trip->cargo_weight_kg} kg.", 'CAPACITY_EXCEEDED', ['order_ids' => ['Vehicle capacity exceeded.']]);
        }
    }

    private function assertEditable(Trip $trip): void
    {
        if (! $trip->status->isEditable()) {
            throw new BusinessRuleException('This trip can no longer be changed.', 'TRIP_LOCKED');
        }
    }

    private function assertSchedule(Trip $trip): void
    {
        if ($trip->planned_departure_at === null || $trip->expected_arrival_at === null) {
            throw new BusinessRuleException('Departure and arrival times are required.', 'TRIP_NOT_SCHEDULED', ['planned_departure_at' => ['Required to schedule.']]);
        }

        if ($trip->expected_arrival_at->lte($trip->planned_departure_at)) {
            throw new BusinessRuleException('Arrival must be after departure.', 'INVALID_SCHEDULE', ['expected_arrival_at' => ['Must be after departure.']]);
        }
    }
}
