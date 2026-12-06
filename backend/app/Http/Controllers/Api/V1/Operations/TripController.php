<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Operations;

use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\TripRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\DriverResource;
use App\Http\Resources\TripResource;
use App\Http\Resources\VehicleResource;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Rules\TenantRule;
use App\Services\Operations\AssignmentService;
use App\Services\Operations\TripService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TripController extends Controller
{
    public const DETAIL = [
        'driver', 'vehicle', 'branch:id,name', 'orders.customer', 'stops', 'deliveries.evidence', 'deliveries.recorder:id,name',
        'assignments.driver', 'assignments.vehicle', 'assignments.assigner:id,name', 'statusHistory.user:id,name',
        'preTripInspection', 'postTripInspection', 'incidents',
    ];

    public function __construct(
        private readonly TripService $trips,
        private readonly AssignmentService $assignments,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Trip::class);

        $request->validate([
            'status' => ['nullable', 'string'],
            'driver_id' => ['nullable', 'integer', TenantRule::exists('drivers')],
            'vehicle_id' => ['nullable', 'integer', TenantRule::exists('vehicles')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $statuses = array_filter(explode(',', (string) $request->query('status', '')));

        $query = Trip::query()->with(['driver', 'vehicle'])->withCount('orders')
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($request->query('driver_id'), fn ($q, $id) => $q->where('driver_id', $id))
            ->when($request->query('vehicle_id'), fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($request->query('from'), fn ($q, $d) => $q->where('planned_departure_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('planned_departure_at', '<=', \Illuminate\Support\Carbon::parse($d)->endOfDay()));

        return TripResource::collection(ListQuery::paginate($query, $request,
            searchable: ['reference', 'origin_address', 'destination_address'],
            sortable: ['reference', 'planned_departure_at', 'status', 'priority', 'created_at'],
            defaultSort: '-planned_departure_at',
        ));
    }

    /** Trips in a date window for the dispatch calendar. */
    public function calendar(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Trip::class);
        $data = $request->validate(['start' => ['required', 'date'], 'end' => ['required', 'date', 'after:start']]);

        $trips = Trip::query()->with(['driver', 'vehicle'])->withCount('orders')
            ->whereNotNull('planned_departure_at')
            ->where('planned_departure_at', '<', $data['end'])
            ->where('expected_arrival_at', '>', $data['start'])
            ->whereNotIn('status', [TripStatus::Cancelled->value])
            ->orderBy('planned_departure_at')
            ->limit(1000)->get();

        return TripResource::collection($trips);
    }

    public function store(TripRequest $request): TripResource
    {
        $this->authorize('create', Trip::class);
        $trip = $this->trips->create($request->tripData(), $request->validated('order_ids', []), $request->boolean('schedule'), $request->user());

        return new TripResource($trip->load(self::DETAIL));
    }

    public function show(Trip $trip): TripResource
    {
        $this->authorize('view', $trip);

        return new TripResource($trip->load(self::DETAIL));
    }

    public function update(TripRequest $request, Trip $trip): TripResource
    {
        $this->authorize('update', $trip);

        return new TripResource($this->trips->update($trip, $request->tripData(), $request->user())->load(self::DETAIL));
    }

    public function schedule(Request $request, Trip $trip): TripResource
    {
        $this->authorize('update', $trip);

        return new TripResource($this->trips->schedule($trip, $request->user())->load(self::DETAIL));
    }

    public function cancel(ReasonRequest $request, Trip $trip): TripResource
    {
        $this->authorize('cancel', $trip);

        return new TripResource($this->trips->cancel($trip, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }

    public function linkOrders(Request $request, Trip $trip): TripResource
    {
        $this->authorize('update', $trip);
        $data = $request->validate(['order_ids' => ['required', 'array', 'min:1', 'max:100'], 'order_ids.*' => ['integer', 'distinct', TenantRule::exists('orders')]]);

        return new TripResource($this->trips->linkOrders($trip, $data['order_ids'], $request->user())->load(self::DETAIL));
    }

    public function unlinkOrder(Request $request, Trip $trip, Order $order): TripResource
    {
        $this->authorize('update', $trip);

        return new TripResource($this->trips->unlinkOrder($trip, $order, $request->user())->load(self::DETAIL));
    }

    public function reorderStops(Request $request, Trip $trip): TripResource
    {
        $this->authorize('update', $trip);
        $data = $request->validate(['stop_ids' => ['required', 'array', 'min:1'], 'stop_ids.*' => ['integer', 'distinct']]);

        return new TripResource($this->trips->reorderStops($trip, $data['stop_ids'])->load(self::DETAIL));
    }

    /** Vehicles and drivers with the reasons each cannot take this trip. */
    public function availability(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('assign', $trip);
        $request->validate(['vehicle_id' => ['nullable', 'integer', TenantRule::exists('vehicles')]]);
        $forVehicle = $request->query('vehicle_id') ? Vehicle::query()->findOrFail((int) $request->query('vehicle_id')) : null;

        $result = $this->assignments->availability($trip, $forVehicle);

        return response()->json(['data' => [
            'vehicles' => $result['vehicles']->map(fn ($r) => ['vehicle' => new VehicleResource($r['vehicle']->load('category')), 'blockers' => $r['blockers']]),
            'drivers' => $result['drivers']->map(fn ($r) => ['driver' => new DriverResource($r['driver']), 'blockers' => $r['blockers']]),
        ]]);
    }

    public function assign(Request $request, Trip $trip): TripResource
    {
        $this->authorize('assign', $trip);
        $data = $request->validate([
            'driver_id' => ['required', 'integer', TenantRule::exists('drivers')->whereNull('deleted_at')],
            'vehicle_id' => ['required', 'integer', TenantRule::exists('vehicles')->whereNull('deleted_at')],
        ]);

        $trip = $this->assignments->assign($trip, Driver::query()->findOrFail($data['driver_id']), Vehicle::query()->findOrFail($data['vehicle_id']), $request->user());

        return new TripResource($trip->load(self::DETAIL));
    }

    /** Dispatcher aborts a running trip (breakdown, accident…). */
    public function fail(Request $request, Trip $trip, \App\Services\Execution\TripExecutionService $execution): TripResource
    {
        $this->authorize('cancel', $trip);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000'], 'mileage' => ['nullable', 'integer', 'min:0']]);

        return new TripResource($execution->fail($trip, $request->user(), $data['reason'], $data['mileage'] ?? null)->load(self::DETAIL));
    }

    public function unassign(Request $request, Trip $trip): TripResource
    {
        $this->authorize('assign', $trip);

        return new TripResource($this->assignments->unassign($trip, $request->user(), $request->input('reason'))->load(self::DETAIL));
    }
}
