<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\InspectionItem;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class InspectionItemPolicy
{
    public function view(User $user, InspectionItem $item): bool
    {
        return Gate::forUser($user)->allows('view', $item->inspection);
    }

    public function update(User $user, InspectionItem $item): bool
    {
        return false;
    }
}
