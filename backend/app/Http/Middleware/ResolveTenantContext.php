<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the tenant for every API request from the authenticated user, and
 * marks the context as enforced so tenant-scoped queries fail closed when no
 * company is known (guests, Super Admins).
 *
 * Runs before SubstituteBindings (see bootstrap/app.php) so that route-model
 * binding is already tenant-scoped.
 */
final class ResolveTenantContext
{
    public function __construct(private readonly TenantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();
        $this->context->enforce();

        $companyId = $request->user()?->company_id;

        if ($companyId !== null) {
            $this->context->set((int) $companyId);
        }

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
