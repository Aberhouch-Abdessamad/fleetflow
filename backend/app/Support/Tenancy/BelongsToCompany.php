<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Exceptions\TenantViolationException;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applied to every tenant-owned model.
 *
 * - Scopes all queries to the current company (see CompanyScope).
 * - Fills company_id on create from the tenant context.
 * - Refuses to create records for another company, or to move a record
 *   between companies.
 *
 * `company_id` must never be mass-assignable on these models.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($context->hasCompany()) {
                if ($model->getAttribute('company_id') === null) {
                    $model->setAttribute('company_id', $context->companyId());
                } elseif ((int) $model->getAttribute('company_id') !== $context->companyId()) {
                    throw new TenantViolationException(sprintf(
                        'Refusing to create %s for a different company.', $model::class
                    ));
                }

                return;
            }

            if ($model->getAttribute('company_id') === null) {
                throw new TenantViolationException(sprintf(
                    'Cannot create %s without a company.', $model::class
                ));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id') && $model->getOriginal('company_id') !== null) {
                throw new TenantViolationException(sprintf(
                    'Refusing to move %s to another company.', $model::class
                ));
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
