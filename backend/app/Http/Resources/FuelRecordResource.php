<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\FuelAnomaly;
use App\Models\FuelRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FuelRecord */
class FuelRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'fuel_type' => $this->fuel_type,
            'quantity_l' => (float) $this->quantity_l,
            'unit_price' => (float) $this->unit_price,
            'total_cost' => (float) $this->total_cost,
            'currency' => $this->currency,
            'odometer' => $this->odometer,
            'full_tank' => $this->full_tank,
            'station' => $this->station,
            'payment_method' => $this->payment_method->value,
            'filled_at' => $this->filled_at?->toIso8601String(),
            'notes' => $this->notes,
            'consumption_l_100km' => $this->consumption_l_100km !== null ? (float) $this->consumption_l_100km : null,
            'anomalies' => array_map(fn (string $a) => ['code' => $a, 'label' => FuelAnomaly::tryFrom($a)?->label() ?? $a], $this->anomalies ?? []),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number', 'name', 'fuel_type'])),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver?->only(['id', 'full_name'])),
            'trip' => $this->whenLoaded('trip', fn () => $this->trip?->only(['id', 'reference'])),
            'submitted_by' => $this->whenLoaded('submitter', fn () => $this->submitter?->only(['id', 'name'])),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->only(['id', 'name'])),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_notes' => $this->review_notes,
            'expense' => $this->whenLoaded('expense', fn () => $this->expense?->only(['id', 'reference', 'status'])),
            'receipts' => AttachmentResource::collection($this->whenLoaded('receipts')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
