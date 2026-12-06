<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'timezone', 'currency', 'distance_unit', 'working_hours', 'fuel_types',
        'notification_preferences', 'maintenance_rules', 'tracking', 'document_reminder_days',
        'block_assignment_on_expired_documents', 'require_pre_trip_inspection', 'allow_order_split',
    ];

    protected function casts(): array
    {
        return [
            'working_hours' => 'array',
            'fuel_types' => 'array',
            'notification_preferences' => 'array',
            'maintenance_rules' => 'array',
            'tracking' => 'array',
            'document_reminder_days' => 'array',
            'block_assignment_on_expired_documents' => 'boolean',
            'require_pre_trip_inspection' => 'boolean',
            'allow_order_split' => 'boolean',
        ];
    }

    /** Tracking rule with fallback to the platform default. */
    public function trackingRule(string $key): mixed
    {
        return $this->tracking[$key] ?? config("fleetflow.company_defaults.tracking.{$key}");
    }
}
