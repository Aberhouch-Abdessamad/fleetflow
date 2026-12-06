<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user's session payload: profile, company, roles and the
 * effective permission set the SPA uses to show or hide UI. The backend
 * enforces every permission independently.
 *
 * @mixin User
 */
class AuthUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $company = $this->company;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->job_title,
            'status' => $this->status->value,
            'is_super_admin' => $this->isSuperAdmin(),
            'roles' => $this->getRoleNames()->values(),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
            // Customer portal accounts only.
            // Loaded explicitly (not through the tenant scope): at sign-in no tenant context exists yet.
            'customer' => $this->customer_id
                ? \App\Models\Customer::query()->withoutGlobalScopes()->where('company_id', $this->company_id)->find($this->customer_id, ['id', 'name', 'company_name'])?->only(['id', 'name', 'company_name'])
                : null,
            'branch' => $this->branch ? ['id' => $this->branch->id, 'name' => $this->branch->name] : null,
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'status' => $company->status->value,
                'has_logo' => $company->logo_path !== null,
                'rejection_reason' => $company->rejection_reason,
                'suspension_reason' => $company->suspension_reason,
                'settings' => $company->settings ? [
                    'timezone' => $company->settings->timezone,
                    'currency' => $company->settings->currency,
                    'distance_unit' => $company->settings->distance_unit,
                ] : null,
            ] : null,
        ];
    }
}
