<?php

declare(strict_types=1);

namespace App\Http\Requests\Fleet;

use App\Http\Requests\ApiRequest;
use App\Models\CompanySetting;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class VehicleRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'registration_number' => is_string($this->registration_number) ? strtoupper(trim($this->registration_number)) : null,
            'vin' => is_string($this->vin) ? strtoupper(trim($this->vin)) : null,
        ], fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->route('vehicle')?->id;
        $fuelTypes = CompanySetting::query()->value('fuel_types') ?? config('fleetflow.company_defaults.fuel_types');

        return [
            'registration_number' => $this->sometimesOnUpdate('required', 'string', 'max:30', TenantRule::unique('vehicles', 'registration_number')->ignore($id)->whereNull('deleted_at')),
            'name' => $this->sometimesOnUpdate('required', 'string', 'max:120'),
            'vehicle_category_id' => $this->sometimesOnUpdate('required', 'integer', TenantRule::exists('vehicle_categories')->where('is_active', true)),
            'brand' => $this->sometimesOnUpdate('required', 'string', 'max:80'),
            'model' => $this->sometimesOnUpdate('required', 'string', 'max:80'),
            'manufacturing_year' => $this->sometimesOnUpdate('required', 'integer', 'min:1950', 'max:'.(now()->year + 1)),
            // VIN: 17 chars, no I/O/Q; unique across the platform (identifies one physical vehicle).
            'vin' => ['sometimes', 'nullable', 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/', Rule::unique('vehicles', 'vin')->ignore($id)],
            'fuel_type' => $this->sometimesOnUpdate('required', Rule::in($fuelTypes)),
            'tank_capacity_l' => ['nullable', 'numeric', 'min:1', 'max:5000'],
            'capacity_kg' => $this->sometimesOnUpdate('required', 'numeric', 'min:0', 'max:200000'),
            'capacity_volume_m3' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500'],
            'current_mileage' => $this->isUpdate() ? ['prohibited'] : ['sometimes', 'integer', 'min:0', 'max:5000000'],
            'branch_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('branches')],
            'purchase_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'vin.regex' => 'A VIN has 17 letters and digits and never contains I, O or Q.',
            'current_mileage.prohibited' => 'Record mileage changes through the mileage history.',
            'fuel_type.in' => 'This fuel type is not enabled for your company.',
        ];
    }
}
