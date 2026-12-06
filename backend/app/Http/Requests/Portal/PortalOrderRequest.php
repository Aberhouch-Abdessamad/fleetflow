<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;

/**
 * Order placed by a customer. Addresses can be picked from the customer's
 * saved addresses or typed in. Customers cannot set priority or internal fields.
 */
class PortalOrderRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $customerId = $this->user()?->customer_id;

        return [
            'pickup_address_id' => ['nullable', 'integer', TenantRule::exists('customer_addresses')->where('customer_id', $customerId)],
            'pickup_address' => ['required_without:pickup_address_id', 'nullable', 'string', 'max:255'],
            'delivery_address_id' => ['nullable', 'integer', TenantRule::exists('customer_addresses')->where('customer_id', $customerId)],
            'delivery_address' => ['required_without:delivery_address_id', 'nullable', 'string', 'max:255'],
            'delivery_contact_name' => ['nullable', 'string', 'max:150'],
            'delivery_contact_phone' => ['nullable', 'string', 'max:40'],
            'package_description' => ['required', 'string', 'min:3', 'max:500'],
            'cargo_weight_kg' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'requested_delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'special_instructions' => ['nullable', 'string', 'max:2000'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:50000'],
        ];
    }
}
