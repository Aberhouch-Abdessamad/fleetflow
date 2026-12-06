<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Trip */
class TripResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $float = fn ($v) => $v !== null ? (float) $v : null;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'trip_type' => $this->trip_type->value,
            'status' => $this->status->value,
            'status_reason' => $this->status_reason,
            'priority' => $this->priority->value,
            'origin_address' => $this->origin_address,
            'origin_latitude' => $float($this->origin_latitude),
            'origin_longitude' => $float($this->origin_longitude),
            'destination_address' => $this->destination_address,
            'destination_latitude' => $float($this->destination_latitude),
            'destination_longitude' => $float($this->destination_longitude),
            'planned_departure_at' => $this->planned_departure_at?->toIso8601String(),
            'expected_arrival_at' => $this->expected_arrival_at?->toIso8601String(),
            'actual_departure_at' => $this->actual_departure_at?->toIso8601String(),
            'actual_arrival_at' => $this->actual_arrival_at?->toIso8601String(),
            'cargo_weight_kg' => (float) $this->cargo_weight_kg,
            'planned_distance_km' => $float($this->planned_distance_km),
            'departure_mileage' => $this->departure_mileage,
            'arrival_mileage' => $this->arrival_mileage,
            'distance_driven_km' => $this->distanceDriven(),
            'notes' => $this->notes,
            'is_late_start' => $this->planned_departure_at !== null && $this->actual_departure_at === null
                && in_array($this->status->value, ['ASSIGNED', 'ACCEPTED', 'SCHEDULED'], true) && $this->planned_departure_at->isPast(),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch?->only(['id', 'name'])),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver ? ['id' => $this->driver->id, 'full_name' => $this->driver->full_name, 'phone' => $this->driver->phone] : null),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle ? ['id' => $this->vehicle->id, 'registration_number' => $this->vehicle->registration_number, 'name' => $this->vehicle->name, 'capacity_kg' => (float) $this->vehicle->capacity_kg] : null),
            'orders' => OrderResource::collection($this->whenLoaded('orders')),
            'orders_count' => $this->whenCounted('orders'),
            'stops' => $this->whenLoaded('stops', fn () => $this->stops->map(fn ($s) => [
                'id' => $s->id, 'sequence' => $s->sequence, 'type' => $s->type, 'order_id' => $s->order_id, 'address' => $s->address,
                'latitude' => $float($s->latitude), 'longitude' => $float($s->longitude),
                'contact_name' => $s->contact_name, 'contact_phone' => $s->contact_phone, 'status' => $s->status->value,
                'arrived_at' => $s->arrived_at?->toIso8601String(), 'completed_at' => $s->completed_at?->toIso8601String(),
            ])),
            'deliveries' => DeliveryResource::collection($this->whenLoaded('deliveries')),
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(fn ($a) => [
                'id' => $a->id, 'status' => $a->status->value, 'driver' => $a->driver?->only(['id', 'full_name']),
                'vehicle' => $a->vehicle?->only(['id', 'registration_number']), 'assigned_by' => $a->assigner?->only(['id', 'name']),
                'responded_at' => $a->responded_at?->toIso8601String(), 'response_note' => $a->response_note, 'created_at' => $a->created_at?->toIso8601String(),
            ])),
            'history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($h) => [
                'id' => $h->id, 'from' => $h->from_status, 'to' => $h->to_status, 'note' => $h->note,
                'user' => $h->user?->only(['id', 'name']), 'created_at' => $h->created_at?->toIso8601String(),
            ])),
            'pre_trip_inspection' => $this->whenLoaded('preTripInspection', fn () => $this->preTripInspection ? ['id' => $this->preTripInspection->id, 'reference' => $this->preTripInspection->reference, 'status' => $this->preTripInspection->status->value] : null),
            'post_trip_inspection' => $this->whenLoaded('postTripInspection', fn () => $this->postTripInspection ? ['id' => $this->postTripInspection->id, 'reference' => $this->postTripInspection->reference, 'status' => $this->postTripInspection->status->value] : null),
            'incidents' => IncidentResource::collection($this->whenLoaded('incidents')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
