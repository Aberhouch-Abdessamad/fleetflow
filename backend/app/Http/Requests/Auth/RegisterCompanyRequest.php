<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rules\Password;

class RegisterCompanyRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'country' => is_string($this->country) ? strtoupper($this->country) : $this->country,
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'admin_email' => is_string($this->admin_email) ? strtolower(trim($this->admin_email)) : $this->admin_email,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Company
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'legal_name' => ['required', 'string', 'min:2', 'max:200'],
            'registration_number' => ['required', 'string', 'max:100', 'unique:companies,registration_number'],
            'email' => ['required', 'email:rfc', 'max:191', 'unique:companies,email'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[+0-9 ()\-.]{6,40}$/'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'city' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:255'],
            'contact_person_name' => ['required', 'string', 'max:150'],
            'contact_person_phone' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9 ()\-.]{6,40}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.config('fleetflow.uploads.logo_max_kb')],

            // First administrator account
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email:rfc', 'max:191', 'unique:users,email'],
            'admin_phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
            'accept_terms' => ['accepted'],
        ];
    }

    /** @return array<string, mixed> */
    public function companyData(): array
    {
        return $this->safe()->only([
            'name', 'legal_name', 'registration_number', 'email', 'phone',
            'country', 'city', 'address', 'contact_person_name', 'contact_person_phone',
        ]);
    }

    /** @return array{name: string, email: string, phone: ?string, password: string} */
    public function adminData(): array
    {
        return [
            'name' => $this->validated('admin_name'),
            'email' => $this->validated('admin_email'),
            'phone' => $this->validated('admin_phone'),
            'password' => $this->validated('password'),
        ];
    }
}
