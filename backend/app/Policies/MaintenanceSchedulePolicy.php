<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MaintenanceSchedule;
use App\Models\User;

class MaintenanceSchedulePolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::MaintenanceView);
    }

    public function manage(User $user, ?MaintenanceSchedule $schedule = null): bool
    {
        return ($schedule === null || $this->sameCompany($user, $schedule)) && $this->allows($user, Permission::MaintenanceManage);
    }
}
