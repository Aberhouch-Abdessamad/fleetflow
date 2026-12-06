<?php

declare(strict_types=1);

namespace App\Http\Requests\Execution;

use App\Http\Requests\ApiRequest;

class LocationBatchRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'points' => ['required', 'array', 'min:1', 'max:100'],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.recorded_at' => ['required', 'date'],
            'points.*.speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'points.*.heading' => ['nullable', 'integer', 'min:0', 'max:360'],
            'points.*.accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }
}
