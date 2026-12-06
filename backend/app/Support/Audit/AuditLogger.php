<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Writes append-only audit entries for sensitive actions.
 */
final class AuditLogger
{
    /** Attributes that must never be written to the audit trail. */
    private const REDACTED = ['password', 'remember_token', 'token'];

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        array $metadata = [],
        ?int $companyId = null,
        ?User $actor = null,
    ): AuditLog {
        $actor ??= auth()->user();
        $request = app()->bound('request') ? request() : null;

        return AuditLog::query()->create([
            'company_id' => $companyId ?? $this->resolveCompanyId($subject, $actor),
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'metadata' => $metadata ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 490, '') : null,
        ]);
    }

    /**
     * Log a model update with only the attributes that actually changed.
     *
     * @param  array<string, mixed>  $original  Attributes before the change.
     * @param  array<string, mixed>  $metadata
     */
    public function logChanges(string $action, Model $subject, array $original, array $metadata = []): ?AuditLog
    {
        $changes = Arr::except($subject->getChanges(), ['updated_at']);

        if ($changes === []) {
            return null;
        }

        return $this->log(
            $action,
            $subject,
            old: Arr::only($original, array_keys($changes)),
            new: $changes,
            metadata: $metadata,
        );
    }

    private function resolveCompanyId(?Model $subject, ?User $actor): ?int
    {
        if ($subject instanceof Company) {
            return (int) $subject->getKey();
        }

        if ($subject !== null && $subject->getAttribute('company_id') !== null) {
            return (int) $subject->getAttribute('company_id');
        }

        return $this->tenant->companyId() ?? $actor?->company_id;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        foreach (self::REDACTED as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = '[redacted]';
            }
        }

        return array_map(
            fn ($v) => $v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format(DATE_ATOM) : $v),
            $values,
        );
    }
}
