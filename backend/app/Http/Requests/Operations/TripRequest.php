<?php

declare(strict_types=1);

namespace App\Http\Requests\Operations;

use App\Enums\Priority;
use App\Enums\TripType;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class TripRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'trip_type' => ['sometimes', Rule::enum(TripType::class)],
            'branch_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('branches')],
            'origin_address' => $this->sometimesOnUpdate('required', 'string', 'max:255'),
            'origin_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'origin_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'destination_address' => $this->sometimesOnUpdate('required', 'string', 'max:255'),
            'destination_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'destination_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'planned_departure_at' => ['sometimes', 'nullable', 'date'],
            'expected_arrival_at' => ['sometimes', 'nullable', 'date', 'after:planned_departure_at'],
            'cargo_weight_kg' => ['sometimes', 'numeric', 'min:0', 'max:200000'],
            'planned_distance_km' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:20000'],
            'priority' => ['sometimes', Rule::enum(Priority::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];

        if (! $this->isUpdate()) {
            $rules['planned_departure_at'][] = 'after:now';
            $rules['order_ids'] = ['sometimes', 'array', 'max:100'];
            $rules['order_ids.*'] = ['integer', 'distinct', TenantRule::exists('orders')];
            $rules['schedule'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function tripData(): array
    {
        return $this->safe()->except(['order_ids', 'schedule']);
    }
}
