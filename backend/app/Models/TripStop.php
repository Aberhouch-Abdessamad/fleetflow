<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StopStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TripStop extends Model
{
    use BelongsToCompany;

    protected $fillable = ['trip_id', 'order_id', 'sequence', 'type', 'address', 'latitude', 'longitude', 'contact_name', 'contact_phone'];

    protected function casts(): array
    {
        return [
            'status' => StopStatus::class,
            'arrived_at' => 'datetime',
            'completed_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }
}
