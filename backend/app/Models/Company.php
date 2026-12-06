<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The tenant. Not tenant-scoped itself; access is controlled by policies.
 *
 * @property int $id
 * @property CompanyStatus $status
 */
class Company extends Model
{
    use HasFactory;

    /**
     * Status and review fields are deliberately excluded: they are only
     * changed by CompanyRegistrationService / CompanyReviewService.
     */
    protected $fillable = [
        'name', 'legal_name', 'registration_number', 'email', 'phone',
        'country', 'city', 'address', 'contact_person_name', 'contact_person_phone',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::Active;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Company admins of this company (used for review notifications). */
    public function admins(): HasMany
    {
        return $this->users()->role(Role::CompanyAdmin->value);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
