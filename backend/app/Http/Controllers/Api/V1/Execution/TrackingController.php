<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Execution;

use App\Enums\Permission;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TrackingAlertResource;
use App\Models\CompanySetting;
use App\Models\Geofence;
use App\Models\TrackingAlert;
use App\Models\TrackingLocation;
use App\Models\Trip;
use App\Services\Execution\TrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TrackingController extends Controller
{
    public function __construct(private readonly TrackingService $tracking)
    {
    }

    /** Running trips with their latest position (or null when none received yet). */
    public function live(Request $request): JsonResponse
    {
        $this->gate($request);

        $trips = Trip::query()->with(['vehicle:id,registration_number,name', 'driver:id,full_name,phone'])
            ->whereIn('status', [TripStatus::InProgress->value, TripStatus::Delayed->value])->get();

        $latest = TrackingLocation::query()
            ->whereIn('id', TrackingLocation::query()->selectRaw('MAX(id)')->whereIn('trip_id', $trips->pluck('id'))->groupBy('trip_id'))
            ->get()->keyBy('trip_id');

        $signalLoss = (int) (CompanySetting::query()->first()?->trackingRule('signal_loss_minutes') ?? 10);

        return response()->json(['data' => $trips->map(fn (Trip $t) => [
            'trip' => ['id' => $t->id, 'reference' => $t->reference, 'status' => $t->status->value, 'destination_address' => $t->destination_address, 'expected_arrival_at' => $t->expected_arrival_at?->toIso8601String()],
            'vehicle' => $t->vehicle?->only(['id', 'registration_number', 'name']),
            'driver' => $t->driver?->only(['id', 'full_name', 'phone']),
            'location' => ($l = $latest->get($t->id)) ? [
                'latitude' => $l->latitude, 'longitude' => $l->longitude, 'speed_kmh' => $l->speed_kmh, 'heading' => $l->heading,
                'accuracy_m' => $l->accuracy_m, 'recorded_at' => $l->recorded_at->toIso8601String(), 'is_demo' => $l->is_demo,
                'is_stale' => $l->recorded_at->lt(now()->subMinutes($signalLoss)),
            ] : null,
        ])->values()]);
    }

    /** Position history of a trip (route trail). */
    public function trail(Request $request, Trip $trip): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::TrackingView->value) || $request->user()->can('view', $trip), 403);

        $points = $trip->locations()->limit(5000)->get(['latitude', 'longitude', 'speed_kmh', 'recorded_at', 'is_demo']);

        return response()->json(['data' => [
            'points' => $points->map(fn ($p) => [$p->latitude, $p->longitude, $p->speed_kmh, $p->recorded_at->toIso8601String(), $p->is_demo]),
            'planned_route' => $this->tracking->plannedRoute($trip),
            'has_demo_points' => $points->contains('is_demo', true),
        ]]);
    }

    public function demoStep(Request $request, Trip $trip): JsonResponse
    {
        $this->gate($request);
        abort_unless($request->user()->hasPermissionTo(Permission::TripsManage->value), 403);
        $location = $this->tracking->simulateStep($trip);

        return response()->json(['data' => $location ? ['latitude' => $location->latitude, 'longitude' => $location->longitude, 'is_demo' => true] : null]);
    }

    public function alerts(Request $request): AnonymousResourceCollection
    {
        $this->gate($request);
        $request->validate(['open' => ['nullable', 'boolean'], 'trip_id' => ['nullable', 'integer']]);

        $alerts = TrackingAlert::query()->with(['trip:id,reference', 'vehicle:id,registration_number', 'acknowledger:id,name'])
            ->when($request->boolean('open'), fn ($q) => $q->whereNull('acknowledged_at'))
            ->when($request->query('trip_id'), fn ($q, $id) => $q->where('trip_id', $id))
            ->latest('occurred_at')->paginate(min(100, (int) $request->query('per_page', 30)));

        return TrackingAlertResource::collection($alerts);
    }

    public function acknowledge(Request $request, TrackingAlert $alert): TrackingAlertResource
    {
        $this->gate($request);
        if ($alert->acknowledged_at === null) {
            $alert->acknowledged_at = now();
            $alert->acknowledged_by = $request->user()->id;
            $alert->save();
        }

        return new TrackingAlertResource($alert->load(['trip:id,reference', 'vehicle:id,registration_number', 'acknowledger:id,name']));
    }

    // ---------------------------------------------------------- Geofences

    public function geofences(Request $request): JsonResponse
    {
        $this->gate($request);

        return response()->json(['data' => Geofence::query()->orderBy('name')->get()]);
    }

    public function saveGeofence(Request $request, ?Geofence $geofence = null): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(Permission::TripsManage->value), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:50', 'max:100000'],
            'alert_on_enter' => ['boolean'],
            'alert_on_exit' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $geofence ??= new Geofence;
        $geofence->fill($data)->save();

        return response()->json(['data' => $geofence]);
    }

    public function deleteGeofence(Request $request, Geofence $geofence): Response
    {
        abort_unless($request->user()->hasPermissionTo(Permission::TripsManage->value), 403);
        $geofence->delete();

        return response()->noContent();
    }

    private function gate(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(Permission::TrackingView->value), 403);
    }
}
