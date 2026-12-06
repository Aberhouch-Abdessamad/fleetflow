<?php

declare(strict_types=1);

namespace App\Http\Requests\Operations;

use App\Http\Requests\ApiRequest;

class CustomerRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => $this->sometimesOnUpdate('required', 'string', 'max:150'),
            'company_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'billing_address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
