<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Http\Requests\ApiRequest;
use App\Models\VehicleCategory;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class VehicleCategoryRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->route('vehicle_category')?->id;

        return [
            'name' => $this->sometimesOnUpdate('required', 'string', 'max:100', TenantRule::unique('vehicle_categories', 'name')->ignore($id)),
            'type' => $this->sometimesOnUpdate('required', Rule::in(VehicleCategory::TYPES)),
            'license_category' => ['sometimes', 'nullable', Rule::in(VehicleCategory::LICENSE_CATEGORIES)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
