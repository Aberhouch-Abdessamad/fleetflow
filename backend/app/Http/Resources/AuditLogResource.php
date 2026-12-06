<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isPlatform = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'action' => $this->action,
            'subject_type' => $this->auditable_type ? \Illuminate\Support\Str::headline(class_basename($this->auditable_type)) : null,
            'subject_id' => $this->auditable_id,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
            'user' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email] : null),
            $this->mergeWhen($isPlatform, fn () => [
                'company' => $this->whenLoaded('company', fn () => $this->company ? ['id' => $this->company->id, 'name' => $this->company->name] : null),
                'user_agent' => $this->user_agent,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
