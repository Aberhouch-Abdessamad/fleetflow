<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\TripStatus;
use App\Http\Controllers\Api\V1\Operations\TripController;
use App\Http\Controllers\Controller;
use App\Http\Resources\DriverResource;
use App\Http\Resources\TripResource;
use App\Models\Driver;
use App\Models\Trip;
use App\Services\Operations\AssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The driver's own view. Every query is restricted to the driver record
 * linked to the signed-in user.
 */
class DriverPortalController extends Controller
{
    public function me(Request $request): DriverResource
    {
        return new DriverResource($this->driver($request)->load(['branch:id,name', 'photo']));
    }

    public function trips(Request $request): AnonymousResourceCollection
    {
        $driver = $this->driver($request);
        $scope = $request->validate(['scope' => ['nullable', Rule::in(['active', 'upcoming', 'today', 'history'])]])['scope'] ?? 'upcoming';

        $query = Trip::query()->with(['vehicle', 'stops'])->withCount('orders')->where('driver_id', $driver->id);

        match ($scope) {
            'active' => $query->whereIn('status', [TripStatus::InProgress->value, TripStatus::Delayed->value]),
            'upcoming' => $query->whereIn('status', [TripStatus::Assigned->value, TripStatus::Accepted->value])->orderBy('planned_departure_at'),
            'today' => $query->whereIn('status', TripStatus::occupyingValues())->whereDate('planned_departure_at', today())->orderBy('planned_departure_at'),
            'history' => $query->whereIn('status', [TripStatus::Completed->value, TripStatus::Failed->value, TripStatus::Cancelled->value])->latest('planned_departure_at'),
        };

        return TripResource::collection($query->paginate(20));
    }

    public function show(Trip $trip): TripResource
    {
        $this->authorize('view', $trip);

        return new TripResource($trip->load(TripController::DETAIL));
    }

    public function accept(Request $request, Trip $trip, AssignmentService $assignments): TripResource
    {
        $this->authorize('respond', $trip);

        return new TripResource($assignments->respond($trip, $request->user(), true, $request->input('note'))->load(TripController::DETAIL));
    }

    public function reject(Request $request, Trip $trip, AssignmentService $assignments): TripResource
    {
        $this->authorize('respond', $trip);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);

        return new TripResource($assignments->respond($trip, $request->user(), false, $data['reason'])->load(TripController::DETAIL));
    }

    private function driver(Request $request): Driver
    {
        return Driver::query()->where('user_id', $request->user()->id)->firstOr(fn () => abort(404, 'No driver profile is linked to your account.'));
    }
}
