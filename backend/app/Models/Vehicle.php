<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VehicleStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property VehicleStatus $status
 */
class Vehicle extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    /** status, current_mileage and activated_at change only through services. */
    protected $fillable = [
        'branch_id', 'vehicle_category_id', 'registration_number', 'name', 'brand', 'model',
        'manufacturing_year', 'vin', 'fuel_type', 'tank_capacity_l', 'capacity_kg', 'capacity_volume_m3',
        'purchase_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => VehicleStatus::class,
            'capacity_kg' => 'decimal:2',
            'tank_capacity_l' => 'decimal:2',
            'capacity_volume_m3' => 'decimal:2',
            'current_mileage' => 'integer',
            'manufacturing_year' => 'integer',
            'purchase_date' => 'date',
            'activated_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('collection', 'photos');
    }

    public function odometerReadings(): HasMany
    {
        return $this->hasMany(OdometerReading::class);
    }
}
