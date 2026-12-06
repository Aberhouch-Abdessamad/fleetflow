<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Enums\MaintenanceType;
use App\Http\Controllers\Controller;
use App\Http\Resources\MaintenanceRecordResource;
use App\Models\CompanySetting;
use App\Models\MaintenanceRecord;
use App\Models\Vehicle;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Completed maintenance history and cost reporting. */
class RecordController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MaintenanceRecord::class);
        $request->validate([
            'vehicle_id' => ['nullable', 'integer'], 'maintenance_type' => ['nullable', Rule::enum(MaintenanceType::class)],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);

        $query = MaintenanceRecord::query()->with(['vehicle', 'workshop', 'request'])
            ->when($request->query('vehicle_id'), fn ($q, $v) => $q->where('vehicle_id', $v))
            ->when($request->query('maintenance_type'), fn ($q, $t) => $q->where('maintenance_type', $t))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('performed_on', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('performed_on', '<=', $d));

        return MaintenanceRecordResource::collection(ListQuery::paginate($query, $request, searchable: ['description', 'invoice_number', 'mechanic'], sortable: ['performed_on', 'total_cost', 'odometer'], defaultSort: '-performed_on'));
    }

    public function show(MaintenanceRecord $maintenanceRecord): MaintenanceRecordResource
    {
        $this->authorize('view', $maintenanceRecord);

        return new MaintenanceRecordResource($maintenanceRecord->load(['vehicle', 'workshop', 'request', 'parts', 'invoice', 'expenses', 'recorder:id,name']));
    }

    public function costs(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MaintenanceRecord::class);
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'vehicle_id' => ['nullable', 'integer']]);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : today();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subMonthsNoOverflow(11)->startOfMonth();

        $base = MaintenanceRecord::query()
            ->whereDate('performed_on', '>=', $from->toDateString())
            ->whereDate('performed_on', '<=', $to->toDateString())
            ->when($data['vehicle_id'] ?? null, fn ($q, $v) => $q->where('vehicle_id', $v));

        $totals = (clone $base)->selectRaw('COUNT(*) as jobs, COALESCE(SUM(labor_cost),0) as labor, COALESCE(SUM(parts_cost),0) as parts, COALESCE(SUM(total_cost),0) as total')->first();
        $byVehicle = (clone $base)->selectRaw('vehicle_id, COUNT(*) as jobs, SUM(total_cost) as total')->groupBy('vehicle_id')->orderByDesc('total')->get();
        $vehicles = Vehicle::withTrashed()->whereIn('id', $byVehicle->pluck('vehicle_id'))->get(['id', 'registration_number', 'name'])->keyBy('id');
        $byType = (clone $base)->selectRaw('maintenance_type, COUNT(*) as jobs, SUM(total_cost) as total')->groupBy('maintenance_type')->orderByDesc('total')->get();
        $perMonth = (clone $base)->get(['performed_on', 'total_cost'])->groupBy(fn ($r) => $r->performed_on->format('Y-m'))
            ->map(fn ($rows, $m) => ['month' => $m, 'total' => round((float) $rows->sum('total_cost'), 2), 'jobs' => $rows->count()])->sortKeys()->values();

        return response()->json(['data' => [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'currency' => CompanySetting::query()->value('currency') ?? config('fleetflow.company_defaults.currency'),
            'totals' => ['jobs' => (int) $totals->jobs, 'labor' => round((float) $totals->labor, 2), 'parts' => round((float) $totals->parts, 2), 'total' => round((float) $totals->total, 2)],
            'by_vehicle' => $byVehicle->map(fn ($r) => ['vehicle' => $vehicles->get($r->vehicle_id)?->only(['id', 'registration_number', 'name']), 'jobs' => (int) $r->jobs, 'total' => round((float) $r->total, 2)]),
            'by_type' => $byType->map(fn ($r) => ['maintenance_type' => $r->maintenance_type instanceof MaintenanceType ? $r->maintenance_type->value : $r->maintenance_type, 'jobs' => (int) $r->jobs, 'total' => round((float) $r->total, 2)]),
            'per_month' => $perMonth,
        ]]);
    }
}
