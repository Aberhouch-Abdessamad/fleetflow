<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Driver;
use App\Support\LicenseCategories;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Driver */
class DriverResource extends JsonResource
{
    /** @var list<string>|null Eligibility blockers, included on detail views only. */
    public ?array $blockers = null;

    /** @param  list<string>  $blockers */
    public function withBlockers(array $blockers): static
    {
        $this->blockers = $blockers;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'employee_number' => $this->employee_number,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'license_number' => $this->license_number,
            'license_categories' => $this->license_categories,
            'effective_license_categories' => LicenseCategories::effective($this->license_categories ?? []),
            'license_expiry' => $this->license_expiry?->toDateString(),
            'license_days_left' => $this->license_expiry ? (int) now()->startOfDay()->diffInDays($this->license_expiry, false) : null,
            'employment_date' => $this->employment_date?->toDateString(),
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'status' => $this->status->value,
            'status_reason' => $this->status_reason,
            'is_approved' => $this->isApproved(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch?->only(['id', 'name'])),
            'user' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'email' => $this->user->email, 'status' => $this->user->status->value] : null),
            'photo' => $this->whenLoaded('photo', fn () => $this->photo ? new AttachmentResource($this->photo) : null),
            'blockers' => $this->when($this->blockers !== null, fn () => $this->blockers),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
