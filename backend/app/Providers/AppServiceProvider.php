<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\MorphMap;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Routing\ResponseFactory as ResponseFactoryContract;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Reset for every request and every queued job.
        $this->app->scoped(TenantContext::class);

        // Keep trailing `.0` on float values in every JSON response so numeric
        // types stay consistent for API consumers (JSON_PRESERVE_ZERO_FRACTION
        // cannot usefully be applied afterwards, because re-encoding a decoded
        // payload has already lost the fractional information).
        $this->app->singleton(ResponseFactoryContract::class, function ($app) {
            return new class($app->make(ViewFactory::class), $app->make(Redirector::class)) extends ResponseFactory
            {
                /** @param  array<string, mixed>  $data */
                public function json($data = [], $status = 200, array $headers = [], $options = 0): JsonResponse
                {
                    return parent::json($data, $status, $headers, $options | JSON_PRESERVE_ZERO_FRACTION);
                }
            };
        });
    }

    public function boot(): void
    {
        // Surface lazy loading and silently discarded attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Stable short names in polymorphic columns (documents, attachments, audit logs…).
        Relation::morphMap(MorphMap::MAP);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
    }
}
