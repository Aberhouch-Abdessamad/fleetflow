<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = ['name', 'company_name', 'email', 'phone', 'billing_address', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderByDesc('is_default')->orderBy('label');
    }

    /** Customer portal accounts. Users are not tenant-scoped, so filter by company too. */
    public function portalUsers(): HasMany
    {
        return $this->hasMany(User::class)->where('users.company_id', $this->company_id);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
