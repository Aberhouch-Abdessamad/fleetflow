<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Workshop;

class WorkshopPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::MaintenanceView);
    }

    public function manage(User $user, ?Workshop $workshop = null): bool
    {
        return ($workshop === null || $this->sameCompany($user, $workshop)) && $this->allows($user, Permission::MaintenanceManage);
    }
}
