<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Company back-office and driver endpoints are for staff only. Customer
 * portal users are refused here even if a permission were misassigned.
 */
final class EnsureStaffUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->customer_id !== null) {
            return response()->json([
                'message' => 'This area is not available to customer accounts.',
                'code' => 'CUSTOMER_ACCOUNT',
            ], 403);
        }

        return $next($request);
    }
}
