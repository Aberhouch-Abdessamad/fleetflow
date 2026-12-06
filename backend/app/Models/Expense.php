<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentMethod;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Expense extends Model
{
    use BelongsToCompany;

    protected $fillable = ['expense_category_id', 'vehicle_id', 'driver_id', 'trip_id', 'amount', 'currency', 'expense_date', 'description', 'vendor', 'invoice_number', 'payment_method'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'expense_date' => 'date',
            'approved_at' => 'datetime', 'paid_at' => 'datetime', 'voided_at' => 'datetime',
            'status' => ExpenseStatus::class, 'payment_method' => PaymentMethod::class,
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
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

    public function fuelRecord(): BelongsTo
    {
        return $this->belongsTo(FuelRecord::class);
    }

    public function maintenanceRecord(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function correctionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'correction_of_id');
    }

    public function correctedBy(): HasOne
    {
        return $this->hasOne(self::class, 'correction_of_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(ExpenseStatusHistory::class)->orderBy('id');
    }

    public function receipts(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('collection', 'receipt');
    }

    /** Created by an automated workflow (fuel approval, maintenance completion). */
    public function isSystemGenerated(): bool
    {
        return $this->fuel_record_id !== null || $this->maintenance_record_id !== null;
    }
}
