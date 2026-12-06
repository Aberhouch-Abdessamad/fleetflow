<?php

declare(strict_types=1);

namespace App\Http\Requests\Execution;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class DeliveryRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'result' => ['required', Rule::in(['DELIVERED', 'FAILED'])],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'failure_reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            // PNG/JPEG/WebP data URL from the signature pad (≤ 1 MB decoded, checked in the service).
            'signature' => ['nullable', 'string', 'max:1500000', 'starts_with:data:image/'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }
}
