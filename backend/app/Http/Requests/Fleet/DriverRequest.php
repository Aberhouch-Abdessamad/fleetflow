<?php

declare(strict_types=1);

namespace App\Http\Requests\Fleet;

use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use App\Support\LicenseCategories;
use Illuminate\Validation\Rule;

class DriverRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->license_number)) {
            $this->merge(['license_number' => strtoupper(trim($this->license_number))]);
        }
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->route('driver')?->id;

        $rules = [
            'full_name' => $this->sometimesOnUpdate('required', 'string', 'max:150'),
            'phone' => $this->sometimesOnUpdate('required', 'string', 'max:40', 'regex:/^[+0-9 ()\-.]{6,40}$/'),
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:191'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'employee_number' => ['sometimes', 'nullable', 'string', 'max:40', TenantRule::unique('drivers', 'employee_number')->ignore($id)->whereNull('deleted_at')],
            'license_number' => $this->sometimesOnUpdate('required', 'string', 'max:60', TenantRule::unique('drivers', 'license_number')->ignore($id)->whereNull('deleted_at')),
            'license_categories' => $this->sometimesOnUpdate('required', 'array', 'min:1'),
            'license_categories.*' => ['string', Rule::in(LicenseCategories::ALL)],
            'license_expiry' => $this->sometimesOnUpdate('required', 'date', 'after:today'),
            'employment_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'branch_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('branches')],
            'emergency_contact_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];

        if (! $this->isUpdate()) {
            $rules['account_mode'] = ['sometimes', Rule::in(['none', 'invite', 'link'])];
            $rules['user_id'] = ['required_if:account_mode,link', 'nullable', 'integer', TenantRule::exists('users')];
            $rules['email'][] = Rule::unique('users', 'email')->where(fn () => $this->input('account_mode') === 'invite');
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function driverData(): array
    {
        return $this->safe()->except(['account_mode', 'user_id']);
    }

    /** @return array{mode: 'none'|'invite'|'link', user_id?: ?int} */
    public function account(): array
    {
        return ['mode' => $this->validated('account_mode', 'none'), 'user_id' => $this->validated('user_id')];
    }
}
