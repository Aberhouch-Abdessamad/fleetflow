<?php

declare(strict_types=1);

namespace App\Http\Requests\Fleet;

use App\Http\Requests\ApiRequest;

class MileageRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reading' => ['required', 'integer', 'min:0', 'max:5000000'],
            'recorded_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }
}
