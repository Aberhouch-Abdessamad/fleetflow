<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Operations;

use App\Enums\OrderStatus;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Http\Resources\TripResource;
use App\Models\Order;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;

/** What a dispatcher needs to act on right now. */
class DispatchController extends Controller
{
    public function board(): JsonResponse
    {
        $this->authorize('viewAny', Trip::class);
        $with = ['driver', 'vehicle'];

        $needsAssignment = Trip::query()->with($with)->withCount('orders')
            ->whereIn('status', [TripStatus::Scheduled->value, TripStatus::Rejected->value])
            ->orderBy('planned_departure_at')->limit(50)->get();

        $awaitingDriver = Trip::query()->with($with)->withCount('orders')
            ->where('status', TripStatus::Assigned->value)->orderBy('planned_departure_at')->limit(50)->get();

        $running = Trip::query()->with($with)->withCount('orders')
            ->whereIn('status', [TripStatus::InProgress->value, TripStatus::Delayed->value])
            ->orderBy('expected_arrival_at')->limit(100)->get();

        $lateStarts = Trip::query()->with($with)->withCount('orders')
            ->whereIn('status', [TripStatus::Assigned->value, TripStatus::Accepted->value, TripStatus::Scheduled->value])
            ->where('planned_departure_at', '<', now())->orderBy('planned_departure_at')->limit(50)->get();

        $unplanned = Order::query()->with('customer')
            ->where('status', OrderStatus::Confirmed->value)
            ->orderByRaw('requested_delivery_date IS NULL')->orderBy('requested_delivery_date')->limit(50)->get();

        $failed = Order::query()->with('customer')->where('status', OrderStatus::Failed->value)->latest('updated_at')->limit(50)->get();

        return response()->json(['data' => [
            'needs_assignment' => TripResource::collection($needsAssignment),
            'awaiting_driver' => TripResource::collection($awaitingDriver),
            'running' => TripResource::collection($running),
            'late_starts' => TripResource::collection($lateStarts),
            'unplanned_orders' => OrderResource::collection($unplanned),
            'failed_orders' => OrderResource::collection($failed),
            'counts' => [
                'pending_orders' => Order::query()->where('status', OrderStatus::Pending->value)->count(),
                'unplanned_orders' => Order::query()->where('status', OrderStatus::Confirmed->value)->count(),
                'delayed_trips' => Trip::query()->where('status', TripStatus::Delayed->value)->count(),
            ],
        ]]);
    }
}
