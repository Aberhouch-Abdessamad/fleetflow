<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Delivery extends Model
{
    use BelongsToCompany;

    protected $fillable = ['trip_id', 'order_id', 'trip_stop_id', 'recipient_name', 'failure_reason', 'notes', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return ['status' => DeliveryStatus::class, 'recorded_at' => 'datetime'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TripStop::class, 'trip_stop_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function evidence(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->whereIn('collection', ['delivery_evidence', 'signature']);
    }
}
