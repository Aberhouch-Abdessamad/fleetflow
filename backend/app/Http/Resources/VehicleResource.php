<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DocumentType;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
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
        $docExpiry = fn (DocumentType $type) => $this->whenLoaded('documents', fn () => $this->documents->firstWhere('type', $type)?->expiry_date?->toDateString());

        return [
            'id' => $this->id,
            'registration_number' => $this->registration_number,
            'name' => $this->name,
            'brand' => $this->brand,
            'model' => $this->model,
            'manufacturing_year' => $this->manufacturing_year,
            'vin' => $this->vin,
            'fuel_type' => $this->fuel_type,
            'capacity_kg' => (float) $this->capacity_kg,
            'tank_capacity_l' => $this->tank_capacity_l !== null ? (float) $this->tank_capacity_l : null,
            'capacity_volume_m3' => $this->capacity_volume_m3 !== null ? (float) $this->capacity_volume_m3 : null,
            'current_mileage' => $this->current_mileage,
            'purchase_date' => $this->purchase_date?->toDateString(),
            'status' => $this->status->value,
            'notes' => $this->notes,
            'activated_at' => $this->activated_at?->toIso8601String(),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id, 'name' => $this->category->name, 'type' => $this->category->type, 'license_category' => $this->category->license_category,
            ] : null),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch?->only(['id', 'name'])),
            // Expiry dates come from the verified documents (single source of truth).
            'insurance_expiry' => $docExpiry(DocumentType::Insurance),
            'registration_expiry' => $docExpiry(DocumentType::VehicleRegistration),
            'technical_inspection_expiry' => $docExpiry(DocumentType::TechnicalInspection),
            'blockers' => $this->when($this->blockers !== null, fn () => $this->blockers),
            'photo' => $this->whenLoaded('photos', fn () => ($p = $this->photos->first()) ? new AttachmentResource($p) : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
