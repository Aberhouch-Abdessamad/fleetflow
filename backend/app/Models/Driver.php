<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DriverStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property DriverStatus $status
 * @property list<string> $license_categories
 */
class Driver extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id', 'employee_number', 'full_name', 'phone', 'email', 'address',
        'license_number', 'license_categories', 'license_expiry', 'employment_date',
        'emergency_contact_name', 'emergency_contact_phone',
    ];

    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
            'license_categories' => 'array',
            'license_expiry' => 'date',
            'employment_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function photo(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachable')->where('collection', 'profile_photo')->latestOfMany();
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function licenseValid(): bool
    {
        return $this->license_expiry !== null && $this->license_expiry->endOfDay()->isFuture();
    }
}
