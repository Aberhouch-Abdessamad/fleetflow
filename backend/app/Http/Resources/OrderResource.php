<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'source' => $this->source ?? 'STAFF',
            'customer' => $this->whenLoaded('customer', fn () => $this->customer?->only(['id', 'name', 'company_name', 'email', 'phone'])),
            'delivery_address_id' => $this->delivery_address_id,
            'pickup_address' => $this->pickup_address,
            'pickup_latitude' => $this->pickup_latitude !== null ? (float) $this->pickup_latitude : null,
            'pickup_longitude' => $this->pickup_longitude !== null ? (float) $this->pickup_longitude : null,
            'delivery_address' => $this->delivery_address,
            'delivery_latitude' => $this->delivery_latitude !== null ? (float) $this->delivery_latitude : null,
            'delivery_longitude' => $this->delivery_longitude !== null ? (float) $this->delivery_longitude : null,
            'delivery_contact_name' => $this->delivery_contact_name,
            'delivery_contact_phone' => $this->delivery_contact_phone,
            'package_description' => $this->package_description,
            'cargo_weight_kg' => (float) $this->cargo_weight_kg,
            'quantity' => $this->quantity,
            'requested_delivery_date' => $this->requested_delivery_date?->toDateString(),
            'special_instructions' => $this->special_instructions,
            'failure_reason' => $this->failure_reason,
            'cancellation_reason' => $this->cancellation_reason,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            // Internal staff may share the tracking link with the customer.
            'tracking_token' => $this->when((bool) $request->user()?->hasPermissionTo('orders.view'), fn () => $this->tracking_token),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id, 'description' => $i->description, 'sku' => $i->sku, 'quantity' => $i->quantity, 'unit_weight_kg' => (float) $i->unit_weight_kg,
            ])),
            'history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($h) => [
                'id' => $h->id, 'from' => $h->from_status, 'to' => $h->to_status, 'note' => $h->note,
                'user' => $h->user?->only(['id', 'name']), 'created_at' => $h->created_at?->toIso8601String(),
            ])),
            'trips' => $this->whenLoaded('trips', fn () => $this->trips->map(fn ($t) => [
                'id' => $t->id, 'reference' => $t->reference, 'status' => $t->status->value, 'planned_departure_at' => $t->planned_departure_at?->toIso8601String(),
            ])),
            'deliveries' => DeliveryResource::collection($this->whenLoaded('deliveries')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
