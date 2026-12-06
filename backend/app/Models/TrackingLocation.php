<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class TrackingLocation extends Model
{
    use BelongsToCompany;

    protected $fillable = ['trip_id', 'vehicle_id', 'driver_id', 'latitude', 'longitude', 'speed_kmh', 'heading', 'accuracy_m', 'recorded_at', 'received_at', 'is_demo'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'speed_kmh' => 'float', 'accuracy_m' => 'float', 'heading' => 'integer', 'recorded_at' => 'datetime', 'received_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    public $timestamps = false;
}
