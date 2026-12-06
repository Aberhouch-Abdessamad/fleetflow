<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Enums\Permission;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class SyncPermissionsRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(Permission::values(Permission::tenant()))],
        ];
    }
}
