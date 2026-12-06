<?php

declare(strict_types=1);

namespace App\Http\Requests\Execution;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

/** Multipart: items[n][template_item_id|result|comment|photos[]]. */
class InspectionSubmitRequest extends ApiRequest
{
    /**
     * Trip inspections inherit their context from the route, so the same
     * validation rules work for both standalone and trip-scoped submissions.
     */
    protected function prepareForValidation(): void
    {
        if ($trip = $this->route('trip')) {
            $this->merge([
                'trip_id' => $trip->id,
                'vehicle_id' => $trip->vehicle_id,
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $vehicleId = $this->route('trip')?->vehicle_id ?? $this->route('vehicle')?->id;

        $vehicleRule = TenantRule::exists('vehicles');
        if ($vehicleId !== null) {
            $vehicleRule = $vehicleRule->where('id', $vehicleId);
        }

        return [
            'type' => ['required', Rule::enum(InspectionType::class)],
            'vehicle_id' => ['required_without:trip_id', 'nullable', 'integer', $vehicleRule],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.template_item_id' => ['required', 'integer', 'distinct', TenantRule::exists('inspection_template_items')],
            'items.*.result' => ['required', Rule::enum(InspectionResult::class)],
            'items.*.comment' => ['nullable', 'string', 'max:1000'],
            'items.*.photos' => ['nullable', 'array', 'max:5'],
            'items.*.photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function results(): array
    {
        return array_values(array_map(fn (array $row, $i) => [
            'template_item_id' => (int) $row['template_item_id'],
            'result' => $row['result'],
            'comment' => $row['comment'] ?? null,
            'photos' => $this->file("items.{$i}.photos") ?? [],
        ], $this->validated('items'), array_keys($this->validated('items'))));
    }
}
