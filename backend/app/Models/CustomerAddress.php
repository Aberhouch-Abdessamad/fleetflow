<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    use BelongsToCompany;

    protected $fillable = ['label', 'address', 'city', 'country', 'postal_code', 'latitude', 'longitude', 'contact_name', 'contact_phone', 'instructions', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function fullAddress(): string
    {
        return implode(', ', array_filter([$this->address, $this->postal_code, $this->city, $this->country]));
    }
}
