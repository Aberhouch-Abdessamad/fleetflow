<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Inspection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Inspection */
class InspectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'odometer' => $this->odometer,
            'notes' => $this->notes,
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number', 'name'])),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver?->only(['id', 'full_name'])),
            'trip' => $this->whenLoaded('trip', fn () => $this->trip?->only(['id', 'reference'])),
            'performed_by' => $this->whenLoaded('performer', fn () => $this->performer?->only(['id', 'name'])),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->only(['id', 'name'])),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_notes' => $this->review_notes,
            'failed_count' => $this->whenLoaded('items', fn () => $this->items->where('result.value', 'FAIL')->count()),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id, 'label' => $i->label, 'is_critical' => $i->is_critical, 'result' => $i->result->value, 'comment' => $i->comment,
                'photos' => $i->relationLoaded('photos') ? AttachmentResource::collection($i->photos) : [],
            ])),
            'issues' => $this->whenLoaded('issues', fn () => $this->issues->map(fn ($x) => [
                'id' => $x->id, 'title' => $x->title, 'severity' => $x->severity, 'status' => $x->status,
                'maintenance_request_id' => $x->maintenance_request_id, 'resolved_at' => $x->resolved_at?->toIso8601String(), 'resolution_notes' => $x->resolution_notes,
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
