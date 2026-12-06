<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    use BelongsToCompany;

    public const FUEL = 'FUEL';

    public const MAINTENANCE = 'MAINTENANCE';

    protected $fillable = ['name', 'code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** System category used by automated workflows; created on first use for older tenants. */
    public static function forCode(string $code): self
    {
        $default = collect(config('fleetflow.default_expense_categories'))->firstWhere('code', $code);

        return self::query()->firstOrCreate(['code' => $code], ['name' => $default['name'] ?? ucfirst(strtolower($code)), 'is_active' => true]);
    }
}
