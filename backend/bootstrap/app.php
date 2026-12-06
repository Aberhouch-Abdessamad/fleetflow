<?php

use App\Exceptions\BusinessRuleException;
use App\Exceptions\TenantViolationException;
use App\Http\Middleware\EnsureCompanyIsActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1',
        'middleware' => ['api', 'auth:sanctum'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'user.active' => EnsureUserIsActive::class,
            'company.active' => EnsureCompanyIsActive::class,
            'super_admin' => EnsureSuperAdmin::class,
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'staff' => \App\Http\Middleware\EnsureStaffUser::class,
            'portal' => \App\Http\Middleware\EnsureCustomerUser::class,
        ]);

        $middleware->api(prepend: [ForceJsonResponse::class], append: [ResolveTenantContext::class]);

        // Tenant context must be set after authentication and BEFORE route-model
        // binding, so bound models are already scoped to the caller's company.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Tenant violations are bugs or attacks: report them, reveal nothing.
        $exceptions->render(fn (TenantViolationException $e) => response()->json([
            'message' => 'Resource not found.',
            'code' => 'NOT_FOUND',
        ], 404));

        $exceptions->render(fn (BusinessRuleException $e) => response()->json(array_filter([
            'message' => $e->getMessage(),
            'code' => $e->errorCode,
            'errors' => $e->errors ?: null,
        ]), $e->status));

        $exceptions->render(fn (ValidationException $e) => response()->json([
            'message' => $e->getMessage(),
            'code' => 'VALIDATION_FAILED',
            'errors' => $e->errors(),
        ], $e->status));

        $exceptions->render(fn (AuthenticationException $e) => response()->json([
            'message' => 'Unauthenticated.',
            'code' => 'UNAUTHENTICATED',
        ], 401));

        $exceptions->render(fn (InvalidSignatureException $e) => response()->json([
            'message' => 'This link is invalid or has expired.',
            'code' => 'INVALID_SIGNATURE',
        ], 403));

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();

            return response()->json([
                'message' => match ($status) {
                    403 => $e->getMessage() !== '' && $e->getMessage() !== 'This action is unauthorized.'
                        ? $e->getMessage() : 'You are not allowed to perform this action.',
                    404 => 'Resource not found.',
                    429 => 'Too many requests. Please slow down.',
                    default => $e->getMessage() ?: 'Request failed.',
                },
                'code' => match ($status) {
                    403 => 'FORBIDDEN',
                    404 => 'NOT_FOUND',
                    405 => 'METHOD_NOT_ALLOWED',
                    429 => 'TOO_MANY_REQUESTS',
                    default => 'HTTP_'.$status,
                },
            ], $status, $e->getHeaders());
        });
    })->create();
