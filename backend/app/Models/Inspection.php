<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Inspection extends Model
{
    use BelongsToCompany;

    protected $fillable = ['inspection_template_id', 'type', 'vehicle_id', 'driver_id', 'trip_id', 'odometer', 'notes'];

    protected function casts(): array
    {
        return ['type' => \App\Enums\InspectionType::class, 'status' => \App\Enums\InspectionStatus::class, 'reviewed_at' => 'datetime', 'odometer' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class)->orderBy('id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(InspectionIssue::class);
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

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id');
    }
}
