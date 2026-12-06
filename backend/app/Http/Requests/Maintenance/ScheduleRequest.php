<?php

declare(strict_types=1);

namespace App\Http\Requests\Maintenance;

use App\Enums\MaintenanceType;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class ScheduleRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'vehicle_id' => [$creating ? 'required' : 'prohibited', 'integer', TenantRule::exists('vehicles')],
            'maintenance_type' => [$creating ? 'required' : 'sometimes', Rule::enum(MaintenanceType::class)],
            'source' => ['nullable', Rule::in(['MANUFACTURER', 'COMPANY'])],
            'interval_km' => ['nullable', 'integer', 'min:100', 'max:1000000'],
            'interval_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'last_performed_km' => ['nullable', 'integer', 'min:0'],
            'last_performed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
