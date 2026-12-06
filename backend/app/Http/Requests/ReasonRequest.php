<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** Generic "reason" payload for rejections, cancellations and suspensions. */
class ReasonRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:2000']];
    }
}
