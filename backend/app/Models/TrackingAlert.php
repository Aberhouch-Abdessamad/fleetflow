<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class TrackingAlert extends Model
{
    use BelongsToCompany;

    protected $fillable = ['trip_id', 'vehicle_id', 'driver_id', 'type', 'severity', 'message', 'data', 'latitude', 'longitude', 'occurred_at', 'is_demo'];

    protected function casts(): array
    {
        return ['type' => \App\Enums\TrackingAlertType::class, 'data' => 'array', 'occurred_at' => 'datetime', 'resolved_at' => 'datetime', 'acknowledged_at' => 'datetime', 'is_demo' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
