<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Geofence extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name', 'latitude', 'longitude', 'radius_m', 'alert_on_enter', 'alert_on_exit', 'is_active'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer', 'alert_on_enter' => 'boolean', 'alert_on_exit' => 'boolean', 'is_active' => 'boolean'];
    }
}
