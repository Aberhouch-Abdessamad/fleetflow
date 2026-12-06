<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceRequest */
class MaintenanceRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'maintenance_type' => $this->maintenance_type->value,
            'priority' => $this->priority->value,
            'source' => $this->source,
            'description' => $this->description,
            'status' => $this->status->value,
            'scheduled_date' => $this->scheduled_date?->toDateString(),
            'assigned_mechanic' => $this->assigned_mechanic,
            'rejection_reason' => $this->rejection_reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number', 'name', 'status', 'current_mileage'])),
            'workshop' => $this->whenLoaded('workshop', fn () => $this->workshop?->only(['id', 'name'])),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester?->only(['id', 'name'])),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->only(['id', 'name'])),
            'schedule_id' => $this->maintenance_schedule_id,
            'issues' => $this->whenLoaded('issues', fn () => $this->issues->map(fn ($i) => [
                'id' => $i->id, 'title' => $i->title, 'severity' => $i->severity, 'status' => $i->status, 'inspection_id' => $i->inspection_id,
            ])),
            'incidents' => $this->whenLoaded('incidents', fn () => $this->incidents->map(fn ($i) => $i->only(['id', 'reference', 'type', 'status']))),
            'record' => new MaintenanceRecordResource($this->whenLoaded('record')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
