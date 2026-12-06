<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Http\Requests\ApiRequest;
use App\Rules\TenantRule;

class DepartmentRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->code)) {
            $this->merge(['code' => strtoupper(trim($this->code))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->route('department')?->id;

        return [
            'name' => $this->sometimesOnUpdate('required', 'string', 'max:150'),
            'code' => $this->sometimesOnUpdate('required', 'string', 'max:30', 'alpha_dash', TenantRule::unique('departments', 'code')->ignore($id)),
            'branch_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('branches')],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
