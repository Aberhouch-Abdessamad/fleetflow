<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Finance;

use App\Enums\FuelStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FuelRecordRequest;
use App\Http\Resources\FuelRecordResource;
use App\Models\Driver;
use App\Models\FuelRecord;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\Finance\FuelService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class FuelController extends Controller
{
    public const DETAIL = ['vehicle', 'driver', 'trip', 'submitter:id,name', 'reviewer:id,name', 'expense', 'receipts'];

    public function __construct(private readonly FuelService $fuel)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $request->validate([
            'status' => ['nullable', Rule::enum(FuelStatus::class)],
            'vehicle_id' => ['nullable', 'integer'],
            'flagged' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);

        $query = FuelRecord::query()->with(['vehicle', 'driver', 'submitter:id,name'])
            ->unless($user->can('viewAny', FuelRecord::class), fn ($q) => $q->where('submitted_by', $user->id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('vehicle_id'), fn ($q, $v) => $q->where('vehicle_id', $v))
            ->when($request->boolean('flagged'), fn ($q) => $q->whereNotNull('anomalies'))
            ->when($request->query('from'), fn ($q, $d) => $q->where('filled_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($request->query('to'), fn ($q, $d) => $q->where('filled_at', '<=', Carbon::parse($d)->endOfDay()));

        return FuelRecordResource::collection(ListQuery::paginate($query, $request, searchable: ['reference', 'station'], sortable: ['filled_at', 'total_cost', 'quantity_l', 'status', 'reference'], defaultSort: '-filled_at'));
    }

    public function show(FuelRecord $fuelRecord): FuelRecordResource
    {
        $this->authorize('view', $fuelRecord);

        return new FuelRecordResource($fuelRecord->load(self::DETAIL));
    }

    /** Back-office entry. */
    public function store(FuelRecordRequest $request): JsonResponse
    {
        $this->authorize('create', FuelRecord::class);
        $vehicle = Vehicle::query()->findOrFail($request->validated('vehicle_id'));
        $trip = $request->validated('trip_id') ? Trip::query()->findOrFail($request->validated('trip_id')) : null;
        if ($trip && $trip->vehicle_id !== $vehicle->id) {
            abort(422, 'The trip does not use this vehicle.');
        }

        $record = $this->fuel->submit($request->safe()->except(['receipts', 'vehicle_id', 'trip_id']), $vehicle, $request->user(), $trip, null, $request->file('receipts') ?? []);

        return (new FuelRecordResource($record->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    /** Driver portal entry: the vehicle comes from the driver's trip. */
    public function storeAsDriver(FuelRecordRequest $request): JsonResponse
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOr(fn () => abort(404, 'No driver profile is linked to your account.'));
        $record = $this->fuel->submitAsDriver($request->safe()->except(['receipts']), $driver, $request->user(), $request->file('receipts') ?? []);

        return (new FuelRecordResource($record->load(self::DETAIL)))->response()->setStatusCode(201);
    }

    public function review(Request $request, FuelRecord $fuelRecord): FuelRecordResource
    {
        $this->authorize('review', $fuelRecord);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['nullable', 'string', 'max:1000', 'required_if:decision,reject'],
        ]);

        $record = $this->fuel->review($fuelRecord, $request->user(), $data['decision'] === 'approve', $data['notes'] ?? null);

        return new FuelRecordResource($record->fresh(self::DETAIL));
    }

    public function analytics(Request $request): JsonResponse
    {
        $this->authorize('viewAny', FuelRecord::class);
        $data = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'vehicle_id' => ['nullable', 'integer'],
        ]);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : today();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subMonthsNoOverflow(6)->startOfMonth();

        return response()->json(['data' => $this->fuel->analytics($from, $to, isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null)]);
    }
}
