<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TrackingAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TrackingAlert */
class TrackingAlertResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'severity' => $this->severity,
            'message' => $this->message,
            'data' => $this->data,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $this->whenLoaded('acknowledger', fn () => $this->acknowledger?->only(['id', 'name'])),
            'is_demo' => $this->is_demo,
            'trip' => $this->whenLoaded('trip', fn () => $this->trip?->only(['id', 'reference'])),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number'])),
        ];
    }
}
