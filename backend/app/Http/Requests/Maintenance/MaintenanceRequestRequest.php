<?php

declare(strict_types=1);

namespace App\Http\Requests\Maintenance;

use App\Enums\MaintenanceType;
use App\Enums\Priority;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class MaintenanceRequestRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'vehicle_id' => [$creating ? 'required' : 'prohibited', 'integer', TenantRule::exists('vehicles')],
            'maintenance_type' => [$creating ? 'required' : 'prohibited', Rule::enum(MaintenanceType::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'description' => [$creating ? 'required' : 'sometimes', 'string', 'min:3', 'max:2000'],
            'workshop_id' => ['nullable', 'integer', TenantRule::exists('workshops')],
            'assigned_mechanic' => ['nullable', 'string', 'max:150'],
            'scheduled_date' => ['nullable', 'date'],
        ];
    }
}
