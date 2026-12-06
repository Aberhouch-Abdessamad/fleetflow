<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Http\Requests\ApiRequest;

class UploadLogoRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.config('fleetflow.uploads.logo_max_kb'), 'dimensions:max_width=4000,max_height=4000'],
        ];
    }
}
