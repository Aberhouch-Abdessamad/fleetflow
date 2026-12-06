<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CompanyStatusChangedNotification;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Super Admin review workflow: approve, reject, suspend, reactivate.
 * Each transition locks the company row, so two reviewers cannot act at once.
 */
final class CompanyReviewService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyProvisioningService $provisioning,
    ) {
    }

    public function approve(Company $company, User $reviewer): Company
    {
        return $this->transition($company, $reviewer, CompanyStatus::Active, null, function (Company $locked) use ($reviewer) {
            $locked->approved_at = now();
            $locked->rejection_reason = null;

            // Activate the registering admin accounts.
            User::query()
                ->where('company_id', $locked->id)
                ->where('status', UserStatus::Pending->value)
                ->update(['status' => UserStatus::Active->value]);

            $this->provisioning->provision($locked);
        });
    }

    public function reject(Company $company, User $reviewer, string $reason): Company
    {
        return $this->transition($company, $reviewer, CompanyStatus::Rejected, $reason, function (Company $locked) use ($reason) {
            $locked->rejection_reason = $reason;
        });
    }

    public function suspend(Company $company, User $reviewer, string $reason): Company
    {
        return $this->transition($company, $reviewer, CompanyStatus::Suspended, $reason, function (Company $locked) use ($reason) {
            $locked->suspended_at = now();
            $locked->suspension_reason = $reason;
        });
    }

    public function reactivate(Company $company, User $reviewer): Company
    {
        return $this->transition($company, $reviewer, CompanyStatus::Active, null, function (Company $locked) {
            $locked->suspended_at = null;
            $locked->suspension_reason = null;
        });
    }

    /**
     * @param  callable(Company): void  $apply
     */
    private function transition(Company $company, User $reviewer, CompanyStatus $target, ?string $reason, callable $apply): Company
    {
        $updated = DB::transaction(function () use ($company, $reviewer, $target, $reason, $apply) {
            /** @var Company $locked */
            $locked = Company::query()->lockForUpdate()->findOrFail($company->id);
            $from = $locked->status;

            if (! $from->canTransitionTo($target)) {
                throw new BusinessRuleException(
                    "A company cannot move from {$from->value} to {$target->value}.",
                    'INVALID_STATUS_TRANSITION',
                );
            }

            $apply($locked);

            $locked->status = $target;
            $locked->reviewed_at = now();
            $locked->reviewed_by = $reviewer->id;
            $locked->save();

            $this->audit->log(
                'company.status_changed',
                $locked,
                old: ['status' => $from->value],
                new: ['status' => $target->value],
                metadata: array_filter(['reason' => $reason]),
                actor: $reviewer,
            );

            return $locked;
        });

        Notification::send(
            $updated->admins()->get(),
            new CompanyStatusChangedNotification($updated, $target, $reason),
        );

        return $updated->refresh();
    }
}
