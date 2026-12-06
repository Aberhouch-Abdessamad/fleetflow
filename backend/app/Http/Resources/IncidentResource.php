<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Incident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Incident */
class IncidentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'type' => $this->type->value,
            'severity' => $this->severity->value,
            'status' => $this->status->value,
            'description' => $this->description,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'trip' => $this->whenLoaded('trip', fn () => $this->trip?->only(['id', 'reference'])),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number'])),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver?->only(['id', 'full_name'])),
            'reported_by' => $this->whenLoaded('reporter', fn () => $this->reporter?->only(['id', 'name'])),
            'handled_by' => $this->whenLoaded('handler', fn () => $this->handler?->only(['id', 'name'])),
            'maintenance_request_id' => $this->maintenance_request_id,
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'resolution_notes' => $this->resolution_notes,
            'photos' => AttachmentResource::collection($this->whenLoaded('photos')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
