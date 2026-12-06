<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OdometerReading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OdometerReading */
class OdometerReadingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reading' => $this->reading,
            'source' => $this->source,
            'recorded_at' => $this->recorded_at?->toIso8601String(),
            'recorded_by' => $this->whenLoaded('recorder', fn () => $this->recorder?->only(['id', 'name'])),
        ];
    }
}
