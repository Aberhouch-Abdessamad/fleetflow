<?php

declare(strict_types=1);

namespace App\Http\Requests\Operations;

use App\Http\Requests\ApiRequest;

class CustomerAddressRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->country)) {
            $this->merge(['country' => strtoupper($this->country)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'label' => $this->sometimesOnUpdate('required', 'string', 'max:80'),
            'address' => $this->sometimesOnUpdate('required', 'string', 'max:255'),
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
