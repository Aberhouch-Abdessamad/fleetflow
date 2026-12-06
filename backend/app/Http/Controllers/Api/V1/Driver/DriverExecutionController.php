<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\InspectionType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Api\V1\Execution\IncidentController;
use App\Http\Controllers\Api\V1\Execution\InspectionController;
use App\Http\Controllers\Api\V1\Operations\TripController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Execution\DeliveryRequest;
use App\Http\Requests\Execution\InspectionSubmitRequest;
use App\Http\Requests\Execution\LocationBatchRequest;
use App\Http\Resources\DeliveryResource;
use App\Http\Resources\IncidentResource;
use App\Http\Resources\InspectionResource;
use App\Http\Resources\InspectionTemplateResource;
use App\Http\Resources\TripResource;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\Trip;
use App\Models\TripStop;
use App\Services\Execution\InspectionService;
use App\Services\Execution\TrackingService;
use App\Services\Execution\TripExecutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Driver actions on their own running trip. Authorised by TripPolicy::execute. */
class DriverExecutionController extends Controller
{
    public function __construct(private readonly TripExecutionService $execution)
    {
    }

    public function checklist(Request $request, Trip $trip, InspectionService $inspections): InspectionTemplateResource|JsonResponse
    {
        $this->authorize('execute', $trip);
        $type = InspectionType::from($request->validate(['type' => ['required', Rule::in(['PRE_TRIP', 'POST_TRIP'])]])['type']);
        $template = $inspections->templateFor($trip->vehicle, $type);

        return $template ? new InspectionTemplateResource($template) : response()->json(['data' => null]);
    }

    public function inspect(InspectionSubmitRequest $request, Trip $trip, InspectionService $inspections): InspectionResource
    {
        $this->authorize('execute', $trip);
        $type = InspectionType::from($request->validated('type'));
        if ($type === InspectionType::Routine) {
            throw new BusinessRuleException('Use a pre-trip or post-trip inspection for trips.', 'INVALID_TYPE');
        }

        $inspection = $inspections->submit($trip->vehicle, $type, $request->results(), $request->user(), $trip, $request->validated('odometer'), $request->validated('notes'));

        return new InspectionResource($inspection->load(InspectionController::DETAIL));
    }

    public function start(Request $request, Trip $trip): TripResource
    {
        $this->authorize('execute', $trip);
        $data = $request->validate(['departure_mileage' => ['required', 'integer', 'min:0', 'max:5000000']]);

        return new TripResource($this->execution->start($trip, $request->user(), (int) $data['departure_mileage'])->load(TripController::DETAIL));
    }

    public function arrive(Request $request, Trip $trip, TripStop $stop): TripResource
    {
        $this->authorize('execute', $trip);
        $this->execution->arrive($trip, $stop, $request->user());

        return new TripResource($trip->refresh()->load(TripController::DETAIL));
    }

    public function deliver(DeliveryRequest $request, Trip $trip, TripStop $stop): DeliveryResource
    {
        $this->authorize('execute', $trip);

        return new DeliveryResource($this->execution->recordDelivery($trip, $stop, $request->safe()->except('photos'), $request->file('photos') ?? [], $request->user()));
    }

    public function delay(Request $request, Trip $trip): TripResource
    {
        $this->authorize('execute', $trip);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000'], 'expected_arrival_at' => ['nullable', 'date', 'after:now']]);

        return new TripResource($this->execution->reportDelay($trip, $request->user(), $data['reason'], isset($data['expected_arrival_at']) ? Carbon::parse($data['expected_arrival_at']) : null)->load(TripController::DETAIL));
    }

    public function resume(Request $request, Trip $trip): TripResource
    {
        $this->authorize('execute', $trip);

        return new TripResource($this->execution->resume($trip, $request->user())->load(TripController::DETAIL));
    }

    public function finish(Request $request, Trip $trip): TripResource
    {
        $this->authorize('execute', $trip);
        $data = $request->validate(['arrival_mileage' => ['required', 'integer', 'min:0', 'max:5000000'], 'notes' => ['nullable', 'string', 'max:2000']]);

        return new TripResource($this->execution->complete($trip, $request->user(), (int) $data['arrival_mileage'], $data['notes'] ?? null)->load(TripController::DETAIL));
    }

    public function locations(LocationBatchRequest $request, Trip $trip, TrackingService $tracking): JsonResponse
    {
        $this->authorize('execute', $trip);
        abort_unless($request->user()->hasPermissionTo('driver.location.share'), 403);

        return response()->json(['data' => $tracking->ingest($trip, $request->validated('points'))]);
    }

    public function inspections(Request $request): AnonymousResourceCollection
    {
        return InspectionResource::collection(Inspection::query()->with(['vehicle', 'trip', 'items'])->where('performed_by', $request->user()->id)->latest()->paginate(20));
    }

    public function incidents(Request $request): AnonymousResourceCollection
    {
        return IncidentResource::collection(Incident::query()->with(IncidentController::DETAIL)->where('reported_by', $request->user()->id)->latest('occurred_at')->paginate(20));
    }
}
