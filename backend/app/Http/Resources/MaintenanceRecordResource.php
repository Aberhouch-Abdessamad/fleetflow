<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\MaintenanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceRecord */
class MaintenanceRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'maintenance_type' => $this->maintenance_type->value,
            'description' => $this->description,
            'scheduled_date' => $this->scheduled_date?->toDateString(),
            'performed_on' => $this->performed_on?->toDateString(),
            'odometer' => $this->odometer,
            'mechanic' => $this->mechanic,
            'labor_cost' => (float) $this->labor_cost,
            'parts_cost' => (float) $this->parts_cost,
            'total_cost' => (float) $this->total_cost,
            'currency' => $this->currency,
            'invoice_number' => $this->invoice_number,
            'notes' => $this->notes,
            'request' => $this->whenLoaded('request', fn () => $this->request?->only(['id', 'reference', 'priority', 'source'])),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle?->only(['id', 'registration_number', 'name'])),
            'workshop' => $this->whenLoaded('workshop', fn () => $this->workshop?->only(['id', 'name'])),
            'recorded_by' => $this->whenLoaded('recorder', fn () => $this->recorder?->only(['id', 'name'])),
            'parts' => $this->whenLoaded('parts', fn () => $this->parts->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'part_number' => $p->part_number,
                'quantity' => (float) $p->quantity, 'unit_cost' => (float) $p->unit_cost, 'total_cost' => (float) $p->total_cost,
            ])),
            'expenses' => $this->whenLoaded('expenses', fn () => $this->expenses->map(fn ($e) => ['id' => $e->id, 'reference' => $e->reference, 'status' => $e->status->value])),
            'invoices' => AttachmentResource::collection($this->whenLoaded('invoice')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
