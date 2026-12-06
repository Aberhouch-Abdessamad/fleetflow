<?php

declare(strict_types=1);

namespace App\Http\Requests\Maintenance;

use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;

class CompleteMaintenanceRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'performed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'odometer' => ['required', 'integer', 'min:0', 'max:9999999'],
            'mechanic' => ['nullable', 'string', 'max:150'],
            'workshop_id' => ['nullable', 'integer', TenantRule::exists('workshops')],
            'labor_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'parts' => ['nullable', 'array', 'max:50'],
            'parts.*.name' => ['required', 'string', 'max:150'],
            'parts.*.part_number' => ['nullable', 'string', 'max:60'],
            'parts.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'parts.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'invoices' => ['nullable', 'array', 'max:5'],
            'invoices.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }
}
