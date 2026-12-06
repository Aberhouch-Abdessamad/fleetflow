<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Http\Requests\ApiRequest;

class UpdateCompanyProfileRequest extends ApiRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'phone' => ['sometimes', 'required', 'string', 'max:40', 'regex:/^[+0-9 ()\-.]{6,40}$/'],
            'country' => ['sometimes', 'required', 'string', 'size:2', 'alpha'],
            'city' => ['sometimes', 'required', 'string', 'max:120'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'contact_person_name' => ['sometimes', 'required', 'string', 'max:150'],
            'contact_person_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
