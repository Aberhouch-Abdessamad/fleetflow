<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class MaintenanceRecord extends Model
{
    use BelongsToCompany;

    protected $fillable = ['maintenance_request_id', 'vehicle_id', 'maintenance_type', 'description', 'scheduled_date', 'performed_on', 'odometer', 'mechanic', 'workshop_id', 'labor_cost', 'parts_cost', 'total_cost', 'currency', 'invoice_number', 'notes'];

    protected function casts(): array
    {
        return ['maintenance_type' => \App\Enums\MaintenanceType::class, 'scheduled_date' => 'date', 'performed_on' => 'date', 'labor_cost' => 'decimal:2', 'parts_cost' => 'decimal:2', 'total_cost' => 'decimal:2', 'odometer' => 'integer'];
    }

    public function parts(): HasMany
    {
        return $this->hasMany(MaintenancePart::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function invoice(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('collection', 'invoice');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Expenses booked for this work (the original and any corrections). */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
