<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Execution;

use App\Enums\IncidentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Execution\IncidentRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\IncidentResource;
use App\Models\Incident;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\Execution\IncidentService;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class IncidentController extends Controller
{
    public const DETAIL = ['trip', 'vehicle', 'driver', 'reporter:id,name', 'handler:id,name', 'photos'];

    public function __construct(private readonly IncidentService $incidents)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Incident::class);
        $request->validate(['status' => ['nullable', Rule::enum(IncidentStatus::class)], 'type' => ['nullable', 'string']]);

        $query = Incident::query()->with(['trip', 'vehicle', 'driver', 'reporter:id,name'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t));

        return IncidentResource::collection(ListQuery::paginate($query, $request, searchable: ['reference', 'description'], sortable: ['occurred_at', 'severity', 'status'], defaultSort: '-occurred_at'));
    }

    public function show(Incident $incident): IncidentResource
    {
        $this->authorize('view', $incident);

        return new IncidentResource($incident->load(self::DETAIL));
    }

    public function store(IncidentRequest $request): IncidentResource
    {
        $this->authorize('create', Incident::class);
        $trip = $request->validated('trip_id') ? Trip::query()->findOrFail($request->validated('trip_id')) : null;
        $vehicle = $request->validated('vehicle_id') ? Vehicle::query()->findOrFail($request->validated('vehicle_id')) : null;

        if ($trip && ! $request->user()->can('view', $trip)) {
            abort(403);
        }

        $incident = $this->incidents->report($request->safe()->except(['photos', 'trip_id', 'vehicle_id']), $trip, $vehicle, $request->user(), $request->file('photos') ?? []);

        return new IncidentResource($incident->load(self::DETAIL));
    }

    public function acknowledge(Request $request, Incident $incident): IncidentResource
    {
        $this->authorize('manage', $incident);

        return new IncidentResource($this->incidents->acknowledge($incident, $request->user())->load(self::DETAIL));
    }

    public function resolve(ReasonRequest $request, Incident $incident): IncidentResource
    {
        $this->authorize('manage', $incident);

        return new IncidentResource($this->incidents->resolve($incident, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }
}
