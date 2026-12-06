<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\FuelRecord;
use App\Models\User;

class FuelRecordPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::FuelView) || $this->allows($user, Permission::FuelReview);
    }

    public function view(User $user, FuelRecord $record): bool
    {
        return $this->sameCompany($user, $record) && ($this->viewAny($user) || $record->submitted_by === $user->id);
    }

    /** Staff entry from the back office (drivers use the driver portal endpoint). */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::FuelReview) || $this->allows($user, Permission::VehiclesManage);
    }

    public function review(User $user, FuelRecord $record): bool
    {
        return $this->sameCompany($user, $record) && $this->allows($user, Permission::FuelReview);
    }

    /** Records and their receipts are immutable once submitted. */
    public function update(User $user, FuelRecord $record): bool
    {
        return false;
    }
}
