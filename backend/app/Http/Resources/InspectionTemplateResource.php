<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\InspectionTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InspectionTemplate */
class InspectionTemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'is_active' => $this->is_active,
            'vehicle_category' => $this->whenLoaded('category', fn () => $this->category?->only(['id', 'name'])),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => $i->only(['id', 'label', 'description', 'is_critical', 'requires_photo_on_fail', 'sort_order']))),
        ];
    }
}
