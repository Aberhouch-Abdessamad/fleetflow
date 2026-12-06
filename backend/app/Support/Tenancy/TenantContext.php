<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Exceptions\TenantViolationException;
use App\Support\Audit\AuditLogger;
use Closure;

/**
 * Holds the tenant (company) for the current unit of work: an HTTP request,
 * a queued job or an explicit `run()` block.
 *
 * Registered as a scoped singleton, so it is reset between requests and
 * between queued jobs.
 */
final class TenantContext
{
    private ?int $companyId = null;

    /** When enforced and no company is set, tenant-scoped queries return nothing. */
    private bool $enforced = false;

    private int $bypassDepth = 0;

    public function set(int $companyId): void
    {
        $this->companyId = $companyId;
    }

    public function enforce(): void
    {
        $this->enforced = true;
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->enforced = false;
        $this->bypassDepth = 0;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function hasCompany(): bool
    {
        return $this->companyId !== null;
    }

    public function isEnforced(): bool
    {
        return $this->enforced;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    public function requireCompanyId(): int
    {
        if ($this->companyId === null) {
            throw new TenantViolationException('A tenant context is required for this operation.');
        }

        return $this->companyId;
    }

    /**
     * Execute a callback in the context of a specific company (jobs, commands).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(int $companyId, Closure $callback): mixed
    {
        $previous = [$this->companyId, $this->enforced];
        $this->companyId = $companyId;
        $this->enforced = true;

        try {
            return $callback();
        } finally {
            [$this->companyId, $this->enforced] = $previous;
        }
    }

    /**
     * Execute a callback with tenant scoping disabled. Every bypass is audited
     * so that cross-tenant access by platform staff is always traceable.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  array<string, mixed>  $metadata
     * @return T
     */
    public function bypass(string $reason, Closure $callback, array $metadata = []): mixed
    {
        app(AuditLogger::class)->log('tenancy.bypass', metadata: ['reason' => $reason, ...$metadata]);

        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
