<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Deliveries (and their evidence files) follow their trip's permissions. */
class DeliveryPolicy
{
    public function view(User $user, Delivery $delivery): bool
    {
        return Gate::forUser($user)->allows('view', $delivery->trip) || ($user->hasPermissionTo('orders.view') && $user->company_id === $delivery->company_id);
    }

    public function update(User $user, Delivery $delivery): bool
    {
        return Gate::forUser($user)->allows('execute', $delivery->trip);
    }
}
