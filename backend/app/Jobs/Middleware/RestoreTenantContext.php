<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use App\Exceptions\TenantViolationException;
use App\Support\Tenancy\TenantContext;
use Closure;

final class RestoreTenantContext
{
    public function handle(object $job, Closure $next): mixed
    {
        $companyId = $job->tenantCompanyId ?? null;

        if ($companyId === null) {
            throw new TenantViolationException(sprintf(
                'Tenant-aware job %s was dispatched without a company.', $job::class
            ));
        }

        return app(TenantContext::class)->run((int) $companyId, fn () => $next($job));
    }
}
