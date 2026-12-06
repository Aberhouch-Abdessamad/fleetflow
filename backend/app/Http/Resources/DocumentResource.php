<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DocumentVersionStatus;
use App\Models\Document;
use App\Models\Driver;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
class DocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'title' => $this->title,
            'is_mandatory' => $this->type->isMandatory(),
            'number' => $this->number,
            'issue_date' => $this->issue_date?->toDateString(),
            'expiry_date' => $this->expiry_date?->toDateString(),
            'days_until_expiry' => $this->daysUntilExpiry(),
            'status' => $this->status->value,
            'current_version' => $this->whenLoaded('currentVersion', fn () => $this->currentVersion ? new DocumentVersionResource($this->currentVersion) : null),
            'pending_version' => $this->whenLoaded('versions', fn () => ($v = $this->versions->first(fn ($v) => $v->status === DocumentVersionStatus::PendingVerification)) ? new DocumentVersionResource($v) : null),
            'versions' => $this->whenLoaded('versions', fn () => DocumentVersionResource::collection($this->versions)),
            'owner' => $this->whenLoaded('documentable', fn () => match (true) {
                $this->documentable instanceof Vehicle => ['type' => 'vehicle', 'id' => $this->documentable->id, 'name' => $this->documentable->registration_number.' · '.$this->documentable->name],
                $this->documentable instanceof Driver => ['type' => 'driver', 'id' => $this->documentable->id, 'name' => $this->documentable->full_name],
                default => null,
            }),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
