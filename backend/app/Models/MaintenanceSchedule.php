<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class MaintenanceSchedule extends Model
{
    use BelongsToCompany;

    protected $fillable = ['vehicle_id', 'maintenance_type', 'source', 'interval_km', 'interval_days', 'last_performed_km', 'last_performed_on', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['maintenance_type' => \App\Enums\MaintenanceType::class, 'last_performed_on' => 'date', 'next_due_on' => 'date', 'last_alerted_at' => 'datetime', 'is_active' => 'boolean', 'interval_km' => 'integer', 'interval_days' => 'integer', 'last_performed_km' => 'integer', 'next_due_km' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }
}
