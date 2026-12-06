<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Incident extends Model
{
    use BelongsToCompany;

    protected $fillable = ['trip_id', 'vehicle_id', 'driver_id', 'type', 'severity', 'description', 'latitude', 'longitude', 'occurred_at'];

    protected function casts(): array
    {
        return ['type' => \App\Enums\IncidentType::class, 'severity' => \App\Enums\Severity::class, 'status' => \App\Enums\IncidentStatus::class, 'occurred_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('collection', 'incident_photo');
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class);
    }
}
