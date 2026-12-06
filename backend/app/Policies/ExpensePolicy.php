<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ExpenseStatus;
use App\Enums\Permission;
use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ExpensesView) || $this->allows($user, Permission::ExpensesApprove);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->sameCompany($user, $expense) && ($this->viewAny($user) || $expense->submitted_by === $user->id);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ExpensesSubmit);
    }

    /** Editing (and adding receipts) is limited to the submitter while pending. */
    public function update(User $user, Expense $expense): bool
    {
        return $this->sameCompany($user, $expense)
            && $expense->status === ExpenseStatus::Pending
            && $expense->submitted_by === $user->id
            && ! $expense->isSystemGenerated();
    }

    public function approve(User $user, Expense $expense): bool
    {
        return $this->sameCompany($user, $expense) && $this->allows($user, Permission::ExpensesApprove);
    }

    public function pay(User $user, Expense $expense): bool
    {
        return $this->sameCompany($user, $expense) && $this->allows($user, Permission::ExpensesPay);
    }

    /** Submitters may withdraw their own pending expense; approvers may void anything open. */
    public function void(User $user, Expense $expense): bool
    {
        if (! $this->sameCompany($user, $expense)) {
            return false;
        }

        return $this->allows($user, Permission::ExpensesApprove)
            || ($expense->status === ExpenseStatus::Pending && $expense->submitted_by === $user->id);
    }

    public function correct(User $user, Expense $expense): bool
    {
        return $this->approve($user, $expense);
    }
}
