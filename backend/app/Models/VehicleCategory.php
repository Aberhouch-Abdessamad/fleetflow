<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VehicleCategory extends Model
{
    use BelongsToCompany, HasFactory;

    public const TYPES = ['CAR', 'VAN', 'PICKUP', 'TRUCK', 'HEAVY_TRUCK', 'MOTORCYCLE', 'BUS', 'OTHER'];

    public const LICENSE_CATEGORIES = ['A', 'A1', 'A2', 'B', 'BE', 'C1', 'C1E', 'C', 'CE', 'D1', 'D1E', 'D', 'DE'];

    protected $fillable = ['name', 'type', 'license_category', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
