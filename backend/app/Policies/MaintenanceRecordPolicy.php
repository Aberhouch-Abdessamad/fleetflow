<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MaintenanceRecord;
use App\Models\User;

class MaintenanceRecordPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::MaintenanceView) || $this->allows($user, Permission::ExpensesView) || $this->allows($user, Permission::ExpensesApprove);
    }

    public function view(User $user, MaintenanceRecord $record): bool
    {
        return $this->sameCompany($user, $record) && $this->viewAny($user);
    }

    /** Completed work and its invoices are part of the financial history. */
    public function update(User $user, MaintenanceRecord $record): bool
    {
        return false;
    }
}
