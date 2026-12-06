<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Customer portal endpoints: the user must be linked to an active customer. */
final class EnsureCustomerUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $customer = $user?->customer_id ? Customer::query()->find($user->customer_id) : null;

        if ($user === null || $customer === null || ! $user->hasPermissionTo(Permission::CustomerPortalAccess->value)) {
            return response()->json(['message' => 'The customer portal is only available to customer accounts.', 'code' => 'PORTAL_ONLY'], 403);
        }
        if (! $customer->is_active) {
            return response()->json(['message' => 'Your customer account is not active. Contact your transport provider.', 'code' => 'CUSTOMER_INACTIVE'], 403);
        }

        return $next($request);
    }
}
