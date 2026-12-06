<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FuelStatus;
use App\Enums\PaymentMethod;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class FuelRecord extends Model
{
    use BelongsToCompany;

    protected $fillable = ['vehicle_id', 'driver_id', 'trip_id', 'fuel_type', 'quantity_l', 'unit_price', 'total_cost', 'currency', 'odometer', 'full_tank', 'station', 'payment_method', 'filled_at', 'notes'];

    protected function casts(): array
    {
        return [
            'quantity_l' => 'decimal:2', 'unit_price' => 'decimal:3', 'total_cost' => 'decimal:2',
            'consumption_l_100km' => 'decimal:2', 'full_tank' => 'boolean', 'odometer' => 'integer',
            'anomalies' => 'array', 'filled_at' => 'datetime', 'reviewed_at' => 'datetime',
            'status' => FuelStatus::class, 'payment_method' => PaymentMethod::class,
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class);
    }

    public function receipts(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('collection', 'receipt');
    }
}
