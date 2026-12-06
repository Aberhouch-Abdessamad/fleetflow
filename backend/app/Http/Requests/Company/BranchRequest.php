<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;

class BranchRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'code' => is_string($this->code) ? strtoupper(trim($this->code)) : null,
            'country' => is_string($this->country) ? strtoupper($this->country) : null,
        ], fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branchId = $this->route('branch')?->id;

        return [
            'name' => $this->sometimesOnUpdate('required', 'string', 'max:150'),
            'code' => $this->sometimesOnUpdate('required', 'string', 'max:30', 'alpha_dash', TenantRule::unique('branches', 'code')->ignore($branchId)),
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'manager_user_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('users')],
            'is_headquarters' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
