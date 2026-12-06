<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Enums\Priority;
use App\Enums\TripStatus;
use App\Enums\VehicleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\CompleteMaintenanceRequest;
use App\Http\Requests\Maintenance\MaintenanceRequestRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\MaintenanceRequestResource;
use App\Models\Driver;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceSchedule;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\Maintenance\MaintenanceScheduleService;
use App\Services\Maintenance\MaintenanceService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class MaintenanceController extends Controller
{
    public const DETAIL = ['vehicle', 'workshop', 'requester:id,name', 'reviewer:id,name', 'issues', 'incidents', 'record.parts', 'record.invoice', 'record.expenses', 'record.workshop', 'record.recorder:id,name'];

    public function __construct(private readonly MaintenanceService $maintenance)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MaintenanceRequest::class);
        $request->validate([
            'status' => ['nullable', 'string'], 'priority' => ['nullable', Rule::enum(Priority::class)],
            'vehicle_id' => ['nullable', 'integer'], 'source' => ['nullable', 'string'], 'open' => ['nullable', 'boolean'],
        ]);

        $query = MaintenanceRequest::query()->with(['vehicle', 'workshop', 'requester:id,name'])
            ->when($request->query('status'), fn ($q, $s) => $q->whereIn('status', explode(',', $s)))
            ->when($request->boolean('open'), fn ($q) => $q->whereIn('status', MaintenanceStatus::openValues()))
            ->when($request->query('priority'), fn ($q, $p) => $q->where('priority', $p))
            ->when($request->query('source'), fn ($q, $s) => $q->where('source', $s))
            ->when($request->query('vehicle_id'), fn ($q, $v) => $q->where('vehicle_id', $v));

        return MaintenanceRequestResource::collection(ListQuery::paginate($query, $request, searchable: ['reference', 'description'], sortable: ['created_at', 'scheduled_date', 'priority', 'status', 'reference'], defaultSort: '-created_at'));
    }

    public function show(MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('view', $maintenanceRequest);

        return new MaintenanceRequestResource($maintenanceRequest->load(self::DETAIL));
    }

    public function store(MaintenanceRequestRequest $request): JsonResponse
    {
        $this->authorize('create', MaintenanceRequest::class);
        $user = $request->user();
        $vehicle = Vehicle::query()->findOrFail($request->validated('vehicle_id'));

        // Drivers may only report on vehicles they are driving or have just driven.
        $source = 'MANUAL';
        if (! $user->can('viewAny', MaintenanceRequest::class)) {
            $driver = Driver::query()->where('user_id', $user->id)->first();
            $drives = $driver && Trip::query()->where('driver_id', $driver->id)->where('vehicle_id', $vehicle->id)
                ->where(fn ($q) => $q->whereIn('status', TripStatus::occupyingValues())->orWhere('actual_arrival_at', '>=', now()->subDays(2)))
                ->exists();
            abort_unless($drives, 403, 'You can only report problems on vehicles assigned to you.');
            $source = 'DRIVER';
        }

        $data = $request->validated();
        // Planning fields are for maintenance managers only.
        if (! $user->hasPermissionTo(\App\Enums\Permission::MaintenanceManage->value)) {
            $data = array_intersect_key($data, array_flip(['maintenance_type', 'priority', 'description']));
        }

        $created = $this->maintenance->request($vehicle, $data, $user, $source);

        return (new MaintenanceRequestResource($created->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    public function update(MaintenanceRequestRequest $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('manage', $maintenanceRequest);

        return new MaintenanceRequestResource($this->maintenance->plan($maintenanceRequest, $request->validated(), $request->user())->load(self::DETAIL));
    }

    public function approve(Request $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('manage', $maintenanceRequest);
        $planning = $request->validate([
            'workshop_id' => ['nullable', 'integer', \App\Rules\TenantRule::exists('workshops')],
            'assigned_mechanic' => ['nullable', 'string', 'max:150'],
            'scheduled_date' => ['nullable', 'date'],
        ]);

        return new MaintenanceRequestResource($this->maintenance->approve($maintenanceRequest, $request->user(), $planning)->load(self::DETAIL));
    }

    public function reject(ReasonRequest $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('manage', $maintenanceRequest);

        return new MaintenanceRequestResource($this->maintenance->reject($maintenanceRequest, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }

    public function cancel(ReasonRequest $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('manage', $maintenanceRequest);

        return new MaintenanceRequestResource($this->maintenance->cancel($maintenanceRequest, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }

    public function start(Request $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('manage', $maintenanceRequest);

        return new MaintenanceRequestResource($this->maintenance->start($maintenanceRequest, $request->user())->load(self::DETAIL));
    }

    public function complete(CompleteMaintenanceRequest $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequestResource
    {
        $this->authorize('manage', $maintenanceRequest);
        $this->maintenance->complete($maintenanceRequest, $request->safe()->except(['invoices']), $request->user(), $request->file('invoices') ?? []);

        return new MaintenanceRequestResource($maintenanceRequest->fresh(self::DETAIL));
    }

    /** Maintenance dashboard figures. */
    public function overview(MaintenanceScheduleService $schedules): JsonResponse
    {
        $this->authorize('viewAny', MaintenanceRequest::class);
        [$reminderKm, $reminderDays] = $this->reminders();

        $byStatus = MaintenanceRequest::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')
            ->mapWithKeys(fn ($c, $s) => [$s instanceof MaintenanceStatus ? $s->value : $s => (int) $c]);

        $due = MaintenanceSchedule::query()->where('is_active', true)->with('vehicle:id,registration_number,name,current_mileage,deleted_at')->get()
            ->filter(fn ($s) => $s->vehicle && ! $s->vehicle->trashed())
            ->map(fn (MaintenanceSchedule $s) => ['schedule' => $s, ...$schedules->state($s, $s->vehicle->current_mileage, $reminderKm, $reminderDays)])
            ->filter(fn ($x) => $x['state'] !== 'ok');

        $monthCost = (float) MaintenanceRecord::query()->whereBetween('performed_on', [now()->startOfMonth()->toDateString(), today()->toDateString()])->sum('total_cost');

        return response()->json(['data' => [
            'by_status' => $byStatus,
            'open' => MaintenanceRequest::query()->whereIn('status', MaintenanceStatus::openValues())->count(),
            'urgent_open' => MaintenanceRequest::query()->whereIn('status', MaintenanceStatus::openValues())->whereIn('priority', [Priority::High->value, Priority::Urgent->value])->count(),
            'vehicles_in_maintenance' => Vehicle::query()->where('status', VehicleStatus::Maintenance->value)->get(['id', 'registration_number', 'name'])
                ->map(fn ($v) => [...$v->only(['id', 'registration_number', 'name']), 'request' => MaintenanceRequest::query()->where('vehicle_id', $v->id)->where('status', MaintenanceStatus::InProgress->value)->first(['id', 'reference', 'started_at', 'maintenance_type'])]),
            'out_of_service' => Vehicle::query()->where('status', VehicleStatus::OutOfService->value)->count(),
            'overdue' => $due->where('state', 'overdue')->count(),
            'due_soon' => $due->where('state', 'due_soon')->count(),
            'due_list' => $due->sortBy(fn ($x) => [$x['state'] === 'overdue' ? 0 : 1, $x['days_left'] ?? PHP_INT_MAX])->take(10)->values()->map(fn ($x) => [
                'schedule_id' => $x['schedule']->id, 'vehicle' => $x['schedule']->vehicle->only(['id', 'registration_number', 'name']),
                'maintenance_type' => $x['schedule']->maintenance_type->value, 'state' => $x['state'], 'km_left' => $x['km_left'], 'days_left' => $x['days_left'],
                'next_due_on' => $x['schedule']->next_due_on?->toDateString(), 'next_due_km' => $x['schedule']->next_due_km,
            ]),
            'cost_this_month' => round($monthCost, 2),
        ]]);
    }

    /** Calendar: planned work and preventive due dates within a range. */
    public function calendar(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MaintenanceRequest::class);
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from']]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay();
        abort_if($from->diffInDays($to) > 100, 422, 'Range too large.');

        $requests = MaintenanceRequest::query()->with('vehicle:id,registration_number')
            ->whereNotIn('status', [MaintenanceStatus::Rejected->value, MaintenanceStatus::Cancelled->value])
            ->where(fn ($q) => $q->whereBetween('scheduled_date', [$from->toDateString(), $to->toDateString()])
                ->orWhere(fn ($q) => $q->whereNull('scheduled_date')->whereBetween('started_at', [$from, $to])))
            ->get()->map(fn (MaintenanceRequest $r) => [
                'id' => "req-{$r->id}", 'kind' => 'request', 'request_id' => $r->id,
                'title' => "{$r->vehicle?->registration_number} · ".ucwords(strtolower(str_replace('_', ' ', $r->maintenance_type->value))),
                'date' => ($r->scheduled_date ?? $r->started_at)?->toDateString(), 'status' => $r->status->value, 'priority' => $r->priority->value,
            ]);

        $due = MaintenanceSchedule::query()->with('vehicle:id,registration_number')->where('is_active', true)
            ->whereBetween('next_due_on', [$from->toDateString(), $to->toDateString()])->get()
            ->map(fn (MaintenanceSchedule $s) => [
                'id' => "due-{$s->id}", 'kind' => 'due', 'schedule_id' => $s->id, 'vehicle_id' => $s->vehicle_id,
                'title' => "Due: {$s->vehicle?->registration_number} · ".ucwords(strtolower(str_replace('_', ' ', $s->maintenance_type->value))),
                'date' => $s->next_due_on->toDateString(), 'status' => 'DUE', 'priority' => null,
            ]);

        return response()->json(['data' => $requests->concat($due)->values()]);
    }

    /** @return array{0: int, 1: int} */
    private function reminders(): array
    {
        $rules = \App\Models\CompanySetting::query()->value('maintenance_rules');
        $rules = is_string($rules) ? json_decode($rules, true) : ($rules ?? []);

        return [(int) ($rules['reminder_km_before'] ?? 1000), (int) ($rules['reminder_days_before'] ?? 14)];
    }
}
