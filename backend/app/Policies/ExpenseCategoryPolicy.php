<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ExpenseCategory;
use App\Models\User;

class ExpenseCategoryPolicy
{
    use Concerns;

    public function manage(User $user, ?ExpenseCategory $category = null): bool
    {
        return ($category === null || $this->sameCompany($user, $category))
            && ($this->allows($user, Permission::ExpensesApprove) || $this->allows($user, Permission::CompanySettingsUpdate));
    }
}
