<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CompanySetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanySetting */
class CompanySettingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'distance_unit' => $this->distance_unit,
            'working_hours' => $this->working_hours,
            'fuel_types' => $this->fuel_types,
            'notification_preferences' => $this->notification_preferences,
            'maintenance_rules' => $this->maintenance_rules,
            'tracking' => array_replace(config('fleetflow.company_defaults.tracking'), $this->tracking ?? []),
            'document_reminder_days' => $this->document_reminder_days,
            'block_assignment_on_expired_documents' => $this->block_assignment_on_expired_documents,
            'require_pre_trip_inspection' => $this->require_pre_trip_inspection,
            'allow_order_split' => $this->allow_order_split,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
