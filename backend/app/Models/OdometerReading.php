<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class OdometerReading extends Model
{
    use BelongsToCompany;

    public const SOURCES = ['MANUAL', 'INITIAL', 'TRIP_START', 'TRIP_END', 'FUEL', 'MAINTENANCE', 'INSPECTION'];

    protected $fillable = ['vehicle_id', 'reading', 'source', 'sourceable_type', 'sourceable_id', 'recorded_by', 'recorded_at'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'reading' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function sourceable(): MorphTo
    {
        return $this->morphTo();
    }
}
