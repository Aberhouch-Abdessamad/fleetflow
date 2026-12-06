<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Enums\DocumentStatus;
use App\Enums\ExpenseStatus;
use App\Enums\FuelStatus;
use App\Enums\IncidentStatus;
use App\Enums\MaintenanceStatus;
use App\Enums\OrderStatus;
use App\Enums\TripStatus;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Driver;
use App\Models\Expense;
use App\Models\FuelRecord;
use App\Models\Incident;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceSchedule;
use App\Models\Order;
use App\Models\TrackingAlert;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company overview. Every figure is computed from the company's own data,
 * and each section is only included when the user may see that module.
 */
class DashboardController extends Controller
{
    public function overview(Request $request, TenantContext $tenant): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::DashboardView->value), 403);

        $companyId = $tenant->requireCompanyId();
        $company = $request->user()->company;

        $users = User::query()->forCurrentCompany()->whereNull('customer_id')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $branches = Branch::query()->count();
        $settings = CompanySetting::query()->first();

        $checklist = [
            ['key' => 'profile', 'label' => 'Complete company profile', 'done' => $company->logo_path !== null && filled($company->contact_person_phone)],
            ['key' => 'branches', 'label' => 'Create at least one branch', 'done' => $branches > 0],
            ['key' => 'settings', 'label' => 'Review regional settings & working hours', 'done' => $settings !== null && $settings->updated_at->gt($settings->created_at)],
            ['key' => 'team', 'label' => 'Invite your team', 'done' => (int) $users->sum() > 1],
        ];

        $recent = $request->user()->hasPermissionTo(Permission::AuditLogsView->value)
            ? AuditLogResource::collection(
                AuditLog::query()->forCompany($companyId)
                    ->where('action', 'not like', 'tenancy.%')
                    ->where('action', 'not like', 'platform.%')
                    ->with('user:id,name,email')
                    ->latest('id')->limit(8)->get()
            )
            : null;

        return response()->json(['data' => [
            ...$this->operations($request->user()),
            'users' => [
                'total' => (int) $users->sum(),
                'active' => (int) ($users[UserStatus::Active->value] ?? 0),
                'inactive' => (int) ($users[UserStatus::Inactive->value] ?? 0),
            ],
            'branches' => [
                'total' => $branches,
                'active' => Branch::query()->where('is_active', true)->count(),
            ],
            'departments' => Department::query()->count(),
            'vehicle_categories' => VehicleCategory::query()->where('is_active', true)->count(),
            'setup_checklist' => $checklist,
            'recent_activity' => $recent,
        ]]);
    }

    /** @return array<string, mixed> */
    private function operations(User $user): array
    {
        $can = fn (Permission ...$p) => collect($p)->contains(fn (Permission $x) => $user->hasPermissionTo($x->value));
        $out = [];

        if ($can(Permission::VehiclesView)) {
            $out['vehicles'] = Vehicle::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')
                ->mapWithKeys(fn ($c, $s) => [$s instanceof \BackedEnum ? $s->value : $s => (int) $c]);
        }
        if ($can(Permission::DriversView)) {
            $out['drivers'] = Driver::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')
                ->mapWithKeys(fn ($c, $s) => [$s instanceof \BackedEnum ? $s->value : $s => (int) $c]);
        }

        if ($can(Permission::TripsView)) {
            $today = [today()->startOfDay(), today()->endOfDay()];
            $last30 = Trip::query()->where('status', TripStatus::Completed->value)->where('completed_at', '>=', now()->subDays(30))
                ->whereNotNull('expected_arrival_at')->whereNotNull('actual_arrival_at')->get(['expected_arrival_at', 'actual_arrival_at']);
            $series = Trip::query()->whereIn('status', [TripStatus::Completed->value, TripStatus::Failed->value])
                ->where('updated_at', '>=', today()->subDays(13))->get(['status', 'completed_at', 'updated_at'])
                ->groupBy(fn ($t) => ($t->completed_at ?? $t->updated_at)->toDateString());

            $out['trips'] = [
                'today' => Trip::query()->whereBetween('planned_departure_at', $today)->whereNotIn('status', [TripStatus::Cancelled->value, TripStatus::Draft->value])->count(),
                'running' => Trip::query()->whereIn('status', [TripStatus::InProgress->value, TripStatus::Delayed->value])->count(),
                'delayed' => Trip::query()->where('status', TripStatus::Delayed->value)->count(),
                'completed_today' => Trip::query()->where('status', TripStatus::Completed->value)->whereBetween('completed_at', $today)->count(),
                'unassigned' => Trip::query()->where('status', TripStatus::Scheduled->value)->whereNull('driver_id')->count(),
                'on_time_rate_30d' => $last30->isNotEmpty() ? round($last30->filter(fn ($t) => $t->actual_arrival_at->lte($t->expected_arrival_at))->count() / $last30->count() * 100, 1) : null,
                'series' => collect(range(13, 0))->map(function ($i) use ($series) {
                    $day = today()->subDays($i)->toDateString();
                    $rows = $series->get($day, collect());

                    return ['date' => $day, 'completed' => $rows->filter(fn ($t) => $t->status === TripStatus::Completed)->count(), 'failed' => $rows->filter(fn ($t) => $t->status === TripStatus::Failed)->count()];
                })->values(),
            ];
        }

        if ($can(Permission::OrdersView)) {
            $out['orders'] = [
                'pending' => Order::query()->where('status', OrderStatus::Pending->value)->count(),
                'to_plan' => Order::query()->where('status', OrderStatus::Confirmed->value)->count(),
                'in_transit' => Order::query()->whereIn('status', [OrderStatus::Assigned->value, OrderStatus::PickedUp->value, OrderStatus::InTransit->value, OrderStatus::OutForDelivery->value])->count(),
                'delivered_today' => Order::query()->where('status', OrderStatus::Delivered->value)->whereDate('delivered_at', today())->count(),
                'failed' => Order::query()->where('status', OrderStatus::Failed->value)->count(),
            ];
        }

        if ($can(Permission::VehiclesView, Permission::DriversView)) {
            $out['expiring_documents'] = Document::query()->with('documentable')
                ->whereNotNull('expiry_date')->where('expiry_date', '<=', today()->addDays(30))
                ->whereIn('status', [DocumentStatus::Valid->value, DocumentStatus::ExpiringSoon->value, DocumentStatus::Expired->value])
                ->orderBy('expiry_date')->limit(8)->get()
                ->filter(fn (Document $d) => $d->documentable !== null && ($d->documentable instanceof Vehicle ? $can(Permission::VehiclesView) : $can(Permission::DriversView)))
                ->map(fn (Document $d) => [
                    'id' => $d->id, 'type' => $d->type->label(), 'expiry_date' => $d->expiry_date->toDateString(), 'days_left' => $d->daysUntilExpiry(),
                    'owner' => $d->documentable instanceof Vehicle
                        ? ['kind' => 'vehicle', 'id' => $d->documentable->id, 'name' => $d->documentable->registration_number]
                        : ['kind' => 'driver', 'id' => $d->documentable->id, 'name' => $d->documentable->full_name],
                ])->values();
        }

        if ($can(Permission::MaintenanceView)) {
            $out['maintenance'] = [
                'open' => MaintenanceRequest::query()->whereIn('status', MaintenanceStatus::openValues())->count(),
                'in_progress' => MaintenanceRequest::query()->where('status', MaintenanceStatus::InProgress->value)->count(),
                'overdue_schedules' => MaintenanceSchedule::query()->where('is_active', true)
                    ->where(fn ($q) => $q->whereDate('next_due_on', '<', today())->orWhereIn('vehicle_id', Vehicle::query()->select('id')->whereColumn('vehicles.current_mileage', '>=', 'maintenance_schedules.next_due_km')))
                    ->count(),
            ];
        }

        if ($can(Permission::TripsView, Permission::VehiclesView)) {
            $out['incidents_open'] = Incident::query()->where('status', '!=', IncidentStatus::Resolved->value)->count();
        }
        if ($can(Permission::TrackingView)) {
            $out['tracking_alerts_open'] = TrackingAlert::query()->whereNull('acknowledged_at')->count();
        }

        if ($can(Permission::ExpensesView, Permission::ExpensesApprove, Permission::ReportsFinancial)) {
            $month = [now()->startOfMonth()->toDateString(), today()->toDateString()];
            $out['finance'] = [
                'currency' => CompanySetting::query()->value('currency') ?? config('fleetflow.company_defaults.currency'),
                'spend_month' => round((float) Expense::query()->whereIn('status', ExpenseStatus::countedValues())->whereBetween('expense_date', $month)->sum('amount'), 2),
                'fuel_month' => round((float) Expense::query()->whereIn('status', ExpenseStatus::countedValues())->whereNotNull('fuel_record_id')->whereBetween('expense_date', $month)->sum('amount'), 2),
                'maintenance_month' => round((float) Expense::query()->whereIn('status', ExpenseStatus::countedValues())->whereNotNull('maintenance_record_id')->whereBetween('expense_date', $month)->sum('amount'), 2),
                'awaiting_approval' => Expense::query()->where('status', ExpenseStatus::Pending->value)->count(),
                'fuel_awaiting_review' => FuelRecord::query()->where('status', FuelStatus::Pending->value)->count(),
            ];
        }

        return $out;
    }
}
