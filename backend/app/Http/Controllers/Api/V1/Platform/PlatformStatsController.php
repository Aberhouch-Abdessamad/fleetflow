<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\CompanyStatus;
use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PlatformStatsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::PlatformStatsView->value), 403);

        $byStatus = Company::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $months = collect(range(5, 0))->map(fn (int $i) => now()->startOfMonth()->subMonths($i));
        $start = $months->first();

        $registrations = Company::query()
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'status'])
            ->groupBy(fn (Company $c) => $c->created_at->format('Y-m'));

        return response()->json(['data' => [
            'companies' => [
                'total' => (int) $byStatus->sum(),
                'by_status' => collect(CompanyStatus::cases())
                    ->mapWithKeys(fn (CompanyStatus $s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)]),
                'awaiting_review' => Company::query()
                    ->where('status', CompanyStatus::Pending->value)
                    ->count(),
            ],
            'users' => [
                'total' => User::query()->whereNotNull('company_id')->count(),
                'active' => User::query()->whereNotNull('company_id')->where('status', UserStatus::Active->value)->count(),
                'active_last_30_days' => User::query()->whereNotNull('company_id')
                    ->where('last_login_at', '>=', now()->subDays(30))->count(),
            ],
            'registrations_by_month' => $months->map(fn (Carbon $m) => [
                'month' => $m->format('Y-m'),
                'total' => $registrations->get($m->format('Y-m'))?->count() ?? 0,
            ])->values(),
        ]]);
    }
}
