<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::CustomersView) || $this->allows($user, Permission::OrdersView);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->sameCompany($user, $customer) && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CustomersManage);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->sameCompany($user, $customer) && $this->allows($user, Permission::CustomersManage);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $this->update($user, $customer);
    }
}
