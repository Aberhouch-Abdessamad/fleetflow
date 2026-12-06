<?php

declare(strict_types=1);

namespace App\Http\Requests\Fleet;

use App\Http\Requests\ApiRequest;

class StatusChangeRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
