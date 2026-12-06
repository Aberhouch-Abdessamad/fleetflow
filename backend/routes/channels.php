<?php

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channels are authorised at POST /api/v1/broadcasting/auth with
| the Sanctum bearer token (see bootstrap/app.php).
*/

// Live tracking for one company — only its own users with tracking access.
Broadcast::channel('company.{companyId}.tracking', function (User $user, int $companyId) {
    return $user->company_id === $companyId && $user->hasPermissionTo(Permission::TrackingView->value);
});

// Personal in-app notifications.
Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id) => $user->id === $id);
