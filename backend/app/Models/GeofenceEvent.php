<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class GeofenceEvent extends Model
{
    use BelongsToCompany;

    protected $fillable = ['geofence_id', 'trip_id', 'vehicle_id', 'event', 'latitude', 'longitude', 'occurred_at', 'is_demo'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
