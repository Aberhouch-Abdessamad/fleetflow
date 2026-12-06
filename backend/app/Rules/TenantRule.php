<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation rules bound to the current tenant. Use these for every
 * relationship to a tenant-owned table, so a record from another company can
 * never be linked by manipulating IDs.
 */
final class TenantRule
{
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)
            ->where('company_id', app(TenantContext::class)->requireCompanyId());
    }

    public static function unique(string $table, string $column): Unique
    {
        return Rule::unique($table, $column)
            ->where('company_id', app(TenantContext::class)->requireCompanyId());
    }
}
