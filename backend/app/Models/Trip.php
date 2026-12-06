<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\TripStatus;
use App\Enums\TripType;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property TripStatus $status
 */
class Trip extends Model
{
    use BelongsToCompany, HasFactory;

    /** Status, assignment, mileage and actual times are set by services only. */
    protected $fillable = [
        'trip_type', 'branch_id', 'origin_address', 'origin_latitude', 'origin_longitude',
        'destination_address', 'destination_latitude', 'destination_longitude',
        'planned_departure_at', 'expected_arrival_at', 'cargo_weight_kg', 'planned_distance_km', 'priority', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => TripStatus::class,
            'trip_type' => TripType::class,
            'priority' => Priority::class,
            'planned_departure_at' => 'datetime',
            'expected_arrival_at' => 'datetime',
            'actual_departure_at' => 'datetime',
            'actual_arrival_at' => 'datetime',
            'completed_at' => 'datetime',
            'cargo_weight_kg' => 'decimal:2',
            'planned_distance_km' => 'decimal:2',
            'departure_mileage' => 'integer',
            'arrival_mileage' => 'integer',
            'origin_latitude' => 'decimal:7', 'origin_longitude' => 'decimal:7',
            'destination_latitude' => 'decimal:7', 'destination_longitude' => 'decimal:7',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'trip_orders')->withPivot('sequence')->withTimestamps()->orderByPivot('sequence');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TripStop::class)->orderBy('sequence');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TripAssignment::class)->latest('id');
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(TripAssignment::class)->whereIn('status', ['PENDING', 'ACCEPTED'])->latestOfMany();
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TripStatusHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function preTripInspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'pre_trip_inspection_id');
    }

    public function postTripInspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'post_trip_inspection_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class)->latest('occurred_at');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(TrackingLocation::class)->orderBy('recorded_at');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(TrackingAlert::class)->latest('occurred_at');
    }

    /** Effective end of the occupied window (running trips may overrun their ETA). */
    public function occupiedUntil(): ?\Illuminate\Support\Carbon
    {
        if ($this->expected_arrival_at === null) {
            return null;
        }

        return $this->status->isRunning() && now()->gt($this->expected_arrival_at) ? now() : $this->expected_arrival_at;
    }

    public function distanceDriven(): ?int
    {
        return $this->arrival_mileage !== null && $this->departure_mileage !== null ? $this->arrival_mileage - $this->departure_mileage : null;
    }
}
