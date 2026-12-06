<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    use Concerns;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::OrdersView);
    }

    public function view(User $user, Order $order): bool
    {
        return $this->sameCompany($user, $order) && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::OrdersManage);
    }

    public function update(User $user, Order $order): bool
    {
        return $this->sameCompany($user, $order) && $this->allows($user, Permission::OrdersManage);
    }
}
