<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\CompanyStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every tenant endpoint: the user must belong to a company, and the
 * company must be ACTIVE.
 */
final class EnsureCompanyIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $user?->company?->fresh();

        if ($company === null) {
            return response()->json([
                'message' => 'This area is only available to company accounts.',
                'code' => 'COMPANY_REQUIRED',
            ], 403);
        }

        if ($company->status !== CompanyStatus::Active) {
            return response()->json([
                'message' => match ($company->status) {
                    CompanyStatus::Pending => 'Your company registration is awaiting approval.',
                    CompanyStatus::Rejected => 'Your company registration was rejected.',
                    CompanyStatus::Suspended => 'Your company account is suspended.',
                    default => 'Your company account is not active.',
                },
                'code' => 'COMPANY_'.$company->status->value,
            ], 403);
        }

        return $next($request);
    }
}
