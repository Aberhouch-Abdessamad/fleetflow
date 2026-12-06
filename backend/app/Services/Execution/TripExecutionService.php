<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\DeliveryStatus;
use App\Enums\InspectionStatus;
use App\Enums\NotificationEvent;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySetting;
use App\Models\Delivery;
use App\Models\Inspection;
use App\Models\Order;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\MileageService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Operations\OrderService;
use App\Services\Operations\ResourceStatusSync;
use App\Services\Operations\TripStateMachine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Running a trip: start → stops & deliveries → (delays, incidents) → finish.
 */
final class TripExecutionService
{
    public function __construct(
        private readonly TripStateMachine $states,
        private readonly ResourceStatusSync $sync,
        private readonly MileageService $mileage,
        private readonly OrderService $orders,
        private readonly AttachmentService $files,
        private readonly NotificationDispatcher $notify,
    ) {
    }

    public function start(Trip $trip, User $by, int $departureMileage): Trip
    {
        return DB::transaction(function () use ($trip, $by, $departureMileage) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($trip->vehicle_id);

            if ($trip->status !== TripStatus::Accepted) {
                throw new BusinessRuleException('Only accepted trips can be started.', 'TRIP_NOT_STARTABLE');
            }

            if ($this->inspectionsRequired($trip)) {
                $inspection = $trip->pre_trip_inspection_id ? Inspection::query()->find($trip->pre_trip_inspection_id) : null;
                if ($inspection === null) {
                    throw new BusinessRuleException('Complete the pre-trip inspection before starting.', 'PRE_TRIP_INSPECTION_REQUIRED');
                }
                if (! $inspection->status->allowsOperation()) {
                    throw new BusinessRuleException('The pre-trip inspection failed. The vehicle cannot be used until it is repaired.', 'PRE_TRIP_INSPECTION_FAILED');
                }
            }

            if ($vehicle->status->value === 'OUT_OF_SERVICE' || $vehicle->status->value === 'MAINTENANCE') {
                throw new BusinessRuleException('The vehicle is not available for service.', 'VEHICLE_UNAVAILABLE');
            }

            $this->mileage->record($vehicle, $departureMileage, 'TRIP_START', $by, $trip);

            $trip->actual_departure_at = now();
            $trip->departure_mileage = $departureMileage;
            $this->states->transition($trip, TripStatus::InProgress, $by);

            foreach ($trip->orders()->get() as $order) {
                if ($order->status === OrderStatus::Assigned) {
                    $this->orders->transition($order, OrderStatus::PickedUp, $by, "Loaded for {$trip->reference}");
                    $this->orders->transition($order, OrderStatus::InTransit, $by);
                }
            }

            $this->sync->vehicle($vehicle);
            $this->sync->driver($trip->driver);

            $this->notify->send(
                NotificationEvent::TripStarted, $trip->company_id,
                "{$trip->reference} started", "{$trip->driver?->full_name} departed with {$vehicle->registration_number}.",
                "/app/trips/{$trip->id}", permissions: [Permission::TripsAssign->value], exclude: $by,
            );

            return $trip;
        });
    }

    public function arrive(Trip $trip, TripStop $stop, User $by): TripStop
    {
        $this->assertRunning($trip);
        $this->assertStopOf($trip, $stop);

        if ($stop->status !== StopStatus::Pending) {
            throw new BusinessRuleException('You have already arrived at this stop.', 'STOP_ALREADY_ARRIVED');
        }

        return DB::transaction(function () use ($trip, $stop, $by) {
            $stop->status = StopStatus::Arrived;
            $stop->arrived_at = now();
            $stop->save();

            $order = $stop->order;
            if ($order && $order->status === OrderStatus::InTransit) {
                $this->orders->transition($order, OrderStatus::OutForDelivery, $by, "Driver arrived at stop {$stop->sequence} of {$trip->reference}");
            }

            return $stop;
        });
    }

    /**
     * @param  array{result: 'DELIVERED'|'FAILED', recipient_name?: ?string, failure_reason?: ?string, notes?: ?string, latitude?: ?float, longitude?: ?float, signature?: ?string}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function recordDelivery(Trip $trip, TripStop $stop, array $data, array $photos, User $by): Delivery
    {
        $this->assertRunning($trip);
        $this->assertStopOf($trip, $stop);

        $delivery = Delivery::query()->where('trip_id', $trip->id)->where('trip_stop_id', $stop->id)->first()
            ?? throw new BusinessRuleException('This stop has no delivery to record.', 'NO_DELIVERY');

        if ($delivery->status !== DeliveryStatus::Pending) {
            throw new BusinessRuleException('The delivery result has already been recorded.', 'DELIVERY_ALREADY_RECORDED');
        }

        $delivered = $data['result'] === DeliveryStatus::Delivered->value;

        if ($delivered && $photos === [] && blank($data['signature'] ?? null)) {
            throw new BusinessRuleException('Proof of delivery is required: a photo or the recipient signature.', 'EVIDENCE_REQUIRED', ['photos' => ['Add a photo or a signature.']]);
        }
        if ($delivered && blank($data['recipient_name'] ?? null)) {
            throw new BusinessRuleException('Enter the name of the person who received the goods.', 'RECIPIENT_REQUIRED', ['recipient_name' => ['Required.']]);
        }
        if (! $delivered && blank($data['failure_reason'] ?? null)) {
            throw new BusinessRuleException('Explain why the delivery failed.', 'REASON_REQUIRED', ['failure_reason' => ['Required.']]);
        }

        return DB::transaction(function () use ($trip, $stop, $delivery, $data, $photos, $by, $delivered) {
            $delivery->fill([
                'recipient_name' => $data['recipient_name'] ?? null,
                'failure_reason' => $delivered ? null : $data['failure_reason'],
                'notes' => $data['notes'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
            ]);
            $delivery->status = $delivered ? DeliveryStatus::Delivered : DeliveryStatus::Failed;
            $delivery->recorded_at = now();
            $delivery->recorded_by = $by->id;
            $delivery->save();

            foreach ($photos as $photo) {
                $this->files->store($delivery, $photo, 'delivery_evidence', $by);
            }
            if (! blank($data['signature'] ?? null)) {
                $this->files->storeDataUrl($delivery, (string) $data['signature'], 'signature', $by);
            }

            $stop->status = StopStatus::Completed;
            $stop->arrived_at ??= now();
            $stop->completed_at = now();
            $stop->save();

            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($delivery->order_id);
            if ($order->status === OrderStatus::InTransit) {
                $this->orders->transition($order, OrderStatus::OutForDelivery, $by);
            }
            if ($delivered) {
                $this->orders->transition($order, OrderStatus::Delivered, $by, 'Received by '.$data['recipient_name'], fn (Order $o) => $o->delivered_at = now());
                $this->notify->send(
                    NotificationEvent::OrderDelivered, $trip->company_id, "{$order->reference} delivered",
                    "Delivered on {$trip->reference}, received by {$data['recipient_name']}.", "/app/orders/{$order->id}",
                    permissions: [Permission::OrdersManage->value], exclude: $by,
                );
            } else {
                $this->orders->transition($order, OrderStatus::Failed, $by, $data['failure_reason'], fn (Order $o) => $o->failure_reason = $data['failure_reason']);
            }

            return $delivery->load('evidence');
        });
    }

    public function reportDelay(Trip $trip, User $by, string $reason, ?\Illuminate\Support\Carbon $newEta = null): Trip
    {
        return DB::transaction(function () use ($trip, $by, $reason, $newEta) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            if ($trip->status !== TripStatus::InProgress) {
                throw new BusinessRuleException('Only trips in progress can be marked as delayed.', 'TRIP_NOT_RUNNING');
            }
            if ($newEta) {
                if ($newEta->lte(now())) {
                    throw new BusinessRuleException('The new arrival time must be in the future.', 'INVALID_ETA', ['expected_arrival_at' => ['Must be in the future.']]);
                }
                $trip->expected_arrival_at = $newEta;
            }
            $this->states->transition($trip, TripStatus::Delayed, $by, $reason, array_filter(['new_eta' => $newEta?->toIso8601String()]));

            $this->notify->send(
                NotificationEvent::TripDelayed, $trip->company_id, "{$trip->reference} is delayed",
                $reason.($newEta ? " New ETA {$newEta->format('D d M H:i')}." : ''), "/app/trips/{$trip->id}",
                permissions: [Permission::TripsAssign->value], severity: 'warning', exclude: $by,
            );

            return $trip;
        });
    }

    public function resume(Trip $trip, User $by): Trip
    {
        return DB::transaction(function () use ($trip, $by) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            if ($trip->status !== TripStatus::Delayed) {
                throw new BusinessRuleException('Only delayed trips can be resumed.', 'TRIP_NOT_DELAYED');
            }

            return $this->states->transition($trip, TripStatus::InProgress, $by, 'Back on schedule');
        });
    }

    public function complete(Trip $trip, User $by, int $arrivalMileage, ?string $notes = null): Trip
    {
        return DB::transaction(function () use ($trip, $by, $arrivalMileage, $notes) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($trip->vehicle_id);
            $this->assertRunning($trip);

            $pending = Delivery::query()->where('trip_id', $trip->id)->where('status', DeliveryStatus::Pending->value)->with('order:id,reference')->get();
            if ($pending->isNotEmpty()) {
                throw new BusinessRuleException('Record the result of every delivery before finishing.', 'DELIVERIES_PENDING', [
                    'deliveries' => $pending->map(fn ($d) => "{$d->order?->reference} has no result")->all(),
                ]);
            }

            if ($this->inspectionsRequired($trip) && $trip->post_trip_inspection_id === null) {
                throw new BusinessRuleException('Complete the post-trip inspection before finishing.', 'POST_TRIP_INSPECTION_REQUIRED');
            }

            if ($arrivalMileage < (int) $trip->departure_mileage) {
                throw new BusinessRuleException('The arrival mileage cannot be lower than the departure mileage.', 'MILEAGE_REGRESSION', ['arrival_mileage' => ['Lower than departure mileage.']]);
            }
            $this->mileage->record($vehicle, $arrivalMileage, 'TRIP_END', $by, $trip);

            $trip->arrival_mileage = $arrivalMileage;
            $trip->actual_arrival_at = now();
            $trip->completed_at = now();
            $this->states->transition($trip, TripStatus::Completed, $by, $notes);

            $this->sync->vehicle($vehicle->refresh());
            $this->sync->driver($trip->driver);

            $delivered = $trip->deliveries()->where('status', DeliveryStatus::Delivered->value)->count();
            $failed = $trip->deliveries()->where('status', DeliveryStatus::Failed->value)->count();
            $this->notify->send(
                NotificationEvent::TripCompleted, $trip->company_id, "{$trip->reference} completed",
                "{$delivered} delivered, {$failed} failed · {$trip->distanceDriven()} km driven.", "/app/trips/{$trip->id}",
                permissions: [Permission::TripsAssign->value], severity: $failed > 0 ? 'warning' : 'info', exclude: $by,
            );

            return $trip;
        });
    }

    /** Abort a running trip (breakdown, accident…). Undelivered orders are marked failed. */
    public function fail(Trip $trip, User $by, string $reason, ?int $mileage = null): Trip
    {
        return DB::transaction(function () use ($trip, $by, $reason, $mileage) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($trip->vehicle_id);
            $this->assertRunning($trip);

            if ($mileage !== null) {
                $this->mileage->record($vehicle, $mileage, 'TRIP_END', $by, $trip);
                $trip->arrival_mileage = $mileage;
            }

            foreach (Delivery::query()->where('trip_id', $trip->id)->where('status', DeliveryStatus::Pending->value)->get() as $delivery) {
                $delivery->status = DeliveryStatus::Failed;
                $delivery->failure_reason = "Trip aborted: {$reason}";
                $delivery->recorded_at = now();
                $delivery->recorded_by = $by->id;
                $delivery->save();

                $order = Order::query()->lockForUpdate()->findOrFail($delivery->order_id);
                if ($order->status === OrderStatus::InTransit) {
                    $this->orders->transition($order, OrderStatus::OutForDelivery, $by);
                }
                if ($order->status->canTransitionTo(OrderStatus::Failed)) {
                    $this->orders->transition($order, OrderStatus::Failed, $by, "Trip aborted: {$reason}", fn (Order $o) => $o->failure_reason = "Trip aborted: {$reason}");
                }
            }
            TripStop::query()->where('trip_id', $trip->id)->whereIn('status', ['PENDING', 'ARRIVED'])->update(['status' => StopStatus::Skipped->value]);

            $trip->actual_arrival_at = now();
            $this->states->transition($trip, TripStatus::Failed, $by, $reason);

            $this->sync->vehicle($vehicle->refresh());
            $this->sync->driver($trip->driver);

            return $trip;
        });
    }

    public function inspectionsRequired(Trip $trip): bool
    {
        return (bool) (CompanySetting::query()->withoutGlobalScopes()->where('company_id', $trip->company_id)->value('require_pre_trip_inspection') ?? true);
    }

    private function assertRunning(Trip $trip): void
    {
        if (! $trip->status->isRunning()) {
            throw new BusinessRuleException('The trip is not under way.', 'TRIP_NOT_RUNNING');
        }
    }

    private function assertStopOf(Trip $trip, TripStop $stop): void
    {
        if ($stop->trip_id !== $trip->id) {
            throw new BusinessRuleException('This stop does not belong to the trip.', 'WRONG_STOP');
        }
    }
}
