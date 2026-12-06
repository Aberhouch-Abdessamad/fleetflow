<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free per-company counters. Must be called inside the transaction that
 * creates the referenced record, so a rollback also releases the number.
 */
class CompanySequence extends Model
{
    protected $fillable = ['company_id', 'key', 'next_value'];

    /** e.g. next('trip', 'TRP') → "TRP-2026-000042" */
    public static function nextReference(string $key, string $prefix, ?int $companyId = null): string
    {
        $companyId ??= app(TenantContext::class)->requireCompanyId();
        $year = now()->year;
        $scopedKey = "{$key}:{$year}";

        return DB::transaction(function () use ($companyId, $scopedKey, $prefix, $year) {
            DB::table('company_sequences')->insertOrIgnore([
                'company_id' => $companyId, 'key' => $scopedKey, 'next_value' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $row = DB::table('company_sequences')
                ->where('company_id', $companyId)->where('key', $scopedKey)
                ->lockForUpdate()->first();

            DB::table('company_sequences')->where('id', $row->id)
                ->update(['next_value' => $row->next_value + 1, 'updated_at' => now()]);

            return sprintf('%s-%d-%06d', $prefix, $year, $row->next_value);
        });
    }
}
