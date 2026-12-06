<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Enums\Role;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class SyncRolesRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::in(array_map(fn (Role $r) => $r->value, Role::assignableByCompany()))],
        ];
    }
}
