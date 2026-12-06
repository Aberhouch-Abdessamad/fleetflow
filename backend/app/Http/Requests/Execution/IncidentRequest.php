<?php

declare(strict_types=1);

namespace App\Http\Requests\Execution;

use App\Enums\IncidentType;
use App\Enums\Severity;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class IncidentRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(IncidentType::class)],
            'severity' => ['required', Rule::enum(Severity::class)],
            'description' => ['required', 'string', 'min:5', 'max:2000'],
            'trip_id' => ['nullable', 'integer', TenantRule::exists('trips')],
            'vehicle_id' => ['nullable', 'integer', TenantRule::exists('vehicles')],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }
}
