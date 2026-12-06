<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['order_id', 'description', 'sku', 'quantity', 'unit_weight_kg'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_weight_kg' => 'decimal:2'];
    }
}
