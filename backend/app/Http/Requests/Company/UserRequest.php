<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Enums\Role;
use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;
use Illuminate\Validation\Rule;

class UserRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $assignable = array_map(fn (Role $r) => $r->value, Role::assignableByCompany());

        $rules = [
            'name' => $this->sometimesOnUpdate('required', 'string', 'max:150'),
            // Login identity is global, so uniqueness is platform-wide.
            'email' => $this->sometimesOnUpdate('required', 'email:rfc', 'max:191', Rule::unique('users', 'email')->ignore($userId)),
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'branch_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('branches')],
            'department_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('departments')],
        ];

        if (! $this->isUpdate()) {
            $rules['roles'] = ['required', 'array', 'min:1'];
            $rules['roles.*'] = ['string', 'distinct', Rule::in($assignable)];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function userData(): array
    {
        return $this->safe()->except(['roles']);
    }

    /** @return list<string> */
    public function roles(): array
    {
        return array_values($this->validated('roles', []));
    }
}
