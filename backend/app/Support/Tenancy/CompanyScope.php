<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        if ($context->hasCompany()) {
            $builder->where($model->qualifyColumn('company_id'), $context->companyId());

            return;
        }

        // Fail closed: an enforced context without a company never sees tenant data.
        if ($context->isEnforced()) {
            $builder->whereRaw('1 = 0');
        }
    }
}
