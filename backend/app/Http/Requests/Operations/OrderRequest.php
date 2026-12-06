<?php

declare(strict_types=1);

namespace App\Http\Requests\Operations;

use App\Enums\Priority;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class OrderRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => $this->sometimesOnUpdate('required', 'integer', TenantRule::exists('customers')->whereNull('deleted_at')),
            'delivery_address_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('customer_addresses')->where('customer_id', $this->input('customer_id', $this->route('order')?->customer_id))],
            'pickup_address' => $this->sometimesOnUpdate('required', 'string', 'max:255'),
            'pickup_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'pickup_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'delivery_address' => $this->sometimesOnUpdate('required', 'string', 'max:255'),
            'delivery_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'delivery_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'delivery_contact_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'delivery_contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'package_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'cargo_weight_kg' => ['sometimes', 'numeric', 'min:0', 'max:100000'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'requested_delivery_date' => ['sometimes', 'nullable', 'date', $this->isUpdate() ? 'nullable' : 'after_or_equal:today'],
            'priority' => ['sometimes', Rule::enum(Priority::class)],
            'special_instructions' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'items' => ['sometimes', 'array', 'max:200'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:50000'],
        ];
    }

    /** @return array<string, mixed> */
    public function orderData(): array
    {
        return $this->safe()->except('items');
    }

    /** @return list<array<string, mixed>>|null */
    public function items(): ?array
    {
        return $this->has('items') ? array_values($this->validated('items', [])) : null;
    }
}
