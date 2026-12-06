<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Enums\PaymentMethod;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class FuelRecordRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $staff = ! $this->is('*driver/*');

        return [
            'vehicle_id' => [$staff ? 'required' : 'prohibited', 'integer', TenantRule::exists('vehicles')],
            'trip_id' => ['nullable', 'integer', TenantRule::exists('trips')],
            'fuel_type' => ['nullable', 'string', 'max:20'],
            'quantity_l' => ['required', 'numeric', 'gt:0', 'max:5000'],
            'unit_price' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'odometer' => ['required', 'integer', 'min:0', 'max:9999999'],
            'full_tank' => ['nullable', 'boolean'],
            'station' => ['nullable', 'string', 'max:150'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'filled_at' => ['nullable', 'date', 'before_or_equal:now', 'after:-60 days'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'receipts' => ['nullable', 'array', 'max:4'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ];
    }
}
