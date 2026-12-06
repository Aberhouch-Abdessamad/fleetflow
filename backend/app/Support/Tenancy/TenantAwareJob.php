<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Jobs\Middleware\RestoreTenantContext;

/**
 * Use on queued jobs and notifications that touch tenant data.
 * Call `$this->captureTenant()` in the constructor; the company is restored
 * by RestoreTenantContext when the job is processed.
 */
trait TenantAwareJob
{
    public ?int $tenantCompanyId = null;

    protected function captureTenant(?int $companyId = null): void
    {
        $this->tenantCompanyId = $companyId ?? app(TenantContext::class)->requireCompanyId();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }
}
