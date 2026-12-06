<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Delivery */
class DeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trip_id' => $this->trip_id,
            'order_id' => $this->order_id,
            'trip_stop_id' => $this->trip_stop_id,
            'status' => $this->status->value,
            'recipient_name' => $this->recipient_name,
            'failure_reason' => $this->failure_reason,
            'notes' => $this->notes,
            'recorded_at' => $this->recorded_at?->toIso8601String(),
            'recorded_by' => $this->whenLoaded('recorder', fn () => $this->recorder?->only(['id', 'name'])),
            'evidence' => AttachmentResource::collection($this->whenLoaded('evidence')),
        ];
    }
}
