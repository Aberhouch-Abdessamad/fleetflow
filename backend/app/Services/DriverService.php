<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DriverStatus;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Driver;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Driver lifecycle: create (INACTIVE, awaiting approval) → documents →
 * verification → approve (AVAILABLE). Operational statuses (ASSIGNED,
 * ON_DUTY) are managed by the trip workflow.
 */
final class DriverService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FleetEligibilityService $eligibility,
        private readonly UserService $users,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{mode: 'none'|'invite'|'link', user_id?: ?int}  $account
     */
    public function create(array $data, array $account, User $by): Driver
    {
        return DB::transaction(function () use ($data, $account, $by) {
            $driver = new Driver($data);
            $driver->license_categories = array_values(array_unique($data['license_categories']));
            $driver->status = DriverStatus::Inactive;
            $driver->save();

            $this->attachAccount($driver, $account, $by);

            $this->audit->log('driver.created', $driver, new: $driver->only(['full_name', 'license_number']), actor: $by);

            return $driver->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Driver $driver, array $data, User $by): Driver
    {
        $original = $driver->getAttributes();
        $driver->fill($data);
        if (isset($data['license_categories'])) {
            $driver->license_categories = array_values(array_unique($data['license_categories']));
        }
        $driver->save();
        $this->audit->logChanges('driver.updated', $driver, $original);

        return $driver;
    }

    /** @param  array{mode: 'none'|'invite'|'link', user_id?: ?int}  $account */
    public function attachAccount(Driver $driver, array $account, User $by): void
    {
        if ($account['mode'] === 'none') {
            return;
        }

        if ($driver->user_id !== null) {
            throw new BusinessRuleException('This driver already has a portal account.', 'DRIVER_HAS_ACCOUNT');
        }

        if ($account['mode'] === 'invite') {
            if (blank($driver->email)) {
                throw new BusinessRuleException('An email address is required to invite the driver.', 'EMAIL_REQUIRED', ['email' => ['Required to create a portal account.']]);
            }
            $user = $this->users->create($driver->company_id, [
                'name' => $driver->full_name,
                'email' => $driver->email,
                'phone' => $driver->phone,
                'job_title' => 'Driver',
                'branch_id' => $driver->branch_id,
            ], [Role::Driver->value], $by);
        } else {
            $user = User::query()->forCurrentCompany()->findOrFail((int) $account['user_id']);
            if (Driver::query()->where('user_id', $user->id)->exists()) {
                throw new BusinessRuleException('That user is already linked to another driver.', 'USER_ALREADY_LINKED', ['user_id' => ['Already linked.']]);
            }
            if (! $user->hasRole(Role::Driver->value)) {
                $user->assignRole(Role::Driver->value);
            }
        }

        $driver->user_id = $user->id;
        $driver->save();
        $this->audit->log('driver.account_linked', $driver, new: ['user_id' => $user->id], actor: $by);
    }

    public function approve(Driver $driver, User $by): Driver
    {
        return DB::transaction(function () use ($driver, $by) {
            /** @var Driver $locked */
            $locked = Driver::query()->lockForUpdate()->findOrFail($driver->id);

            if ($locked->isApproved()) {
                throw new BusinessRuleException('This driver is already approved.', 'ALREADY_APPROVED');
            }

            $blockers = $this->eligibility->driverApprovalBlockers($locked);
            if ($blockers !== []) {
                throw new BusinessRuleException('The driver cannot be approved yet.', 'DRIVER_NOT_READY', ['status' => $blockers]);
            }

            $locked->approved_at = now();
            $locked->approved_by = $by->id;
            $locked->status = DriverStatus::Available;
            $locked->status_reason = null;
            $locked->save();

            $this->audit->log('driver.approved', $locked, ['status' => DriverStatus::Inactive->value], ['status' => DriverStatus::Available->value], actor: $by);

            return $locked;
        });
    }

    public function changeStatus(Driver $driver, DriverStatus $target, User $by, ?string $reason = null): Driver
    {
        return DB::transaction(function () use ($driver, $target, $by, $reason) {
            /** @var Driver $locked */
            $locked = Driver::query()->lockForUpdate()->findOrFail($driver->id);
            $from = $locked->status;

            if (! $locked->isApproved()) {
                throw new BusinessRuleException('Approve the driver before changing their status.', 'DRIVER_NOT_APPROVED');
            }

            if (! in_array($target, $from->manualTargets(), true)) {
                throw new BusinessRuleException("A driver cannot be changed from {$from->value} to {$target->value} manually.", 'INVALID_STATUS_TRANSITION');
            }

            if ($target === DriverStatus::Suspended && blank($reason)) {
                throw new BusinessRuleException('A reason is required to suspend a driver.', 'REASON_REQUIRED', ['reason' => ['Required.']]);
            }

            if ($target === DriverStatus::Available && ! $locked->licenseValid()) {
                throw new BusinessRuleException('The driving licence has expired.', 'LICENSE_EXPIRED');
            }

            if (in_array($target, [DriverStatus::Suspended, DriverStatus::OnLeave, DriverStatus::Inactive], true) && $this->hasUpcomingTrips($locked)) {
                throw new BusinessRuleException('The driver still has upcoming assigned trips. Reassign them first.', 'DRIVER_HAS_TRIPS');
            }

            $locked->status = $target;
            $locked->status_reason = $reason;
            $locked->save();

            $this->audit->log('driver.status_changed', $locked, ['status' => $from->value], ['status' => $target->value], array_filter(['reason' => $reason]), actor: $by);

            return $locked;
        });
    }

    public function setOperationalStatus(Driver $driver, DriverStatus $status, string $reason): void
    {
        $from = $driver->status;
        if ($from === $status) {
            return;
        }
        $driver->status = $status;
        $driver->save();
        $this->audit->log('driver.status_changed', $driver, ['status' => $from->value], ['status' => $status->value], ['reason' => $reason]);
    }

    public function delete(Driver $driver, User $by): void
    {
        if ($driver->status->isOperational() || $this->hasUpcomingTrips($driver)) {
            throw new BusinessRuleException('A driver with assigned or active trips cannot be removed.', 'DRIVER_BUSY');
        }

        if (DB::table('trips')->where('driver_id', $driver->id)->exists()) {
            throw new BusinessRuleException('This driver has trip history. Deactivate them instead.', 'DRIVER_HAS_HISTORY');
        }

        $this->audit->log('driver.deleted', $driver, old: $driver->only(['full_name', 'license_number']), actor: $by);
        $driver->delete();
    }

    private function hasUpcomingTrips(Driver $driver): bool
    {
        return DB::table('trips')
            ->where('driver_id', $driver->id)
            ->whereIn('status', ['ASSIGNED', 'ACCEPTED', 'IN_PROGRESS', 'DELAYED'])
            ->exists();
    }
}
