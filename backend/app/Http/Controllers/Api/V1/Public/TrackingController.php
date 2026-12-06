<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Enums\OrderStatus;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

/**
 * Customer-facing tracking by opaque token. Deliberately limited: no driver
 * identity, phone numbers, internal notes or live coordinates.
 */
class TrackingController extends Controller
{
    public function show(string $token): JsonResponse
    {
        abort_unless(strlen($token) === 40 && ctype_alnum($token), 404);

        $order = Order::query()->withoutGlobalScopes()->with(['company:id,name', 'statusHistory' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('tracking_token', $token)->first();
        abort_if($order === null, 404);

        $trip = $order->trips()->withoutGlobalScopes()->whereIn('trips.status', TripStatus::occupyingValues())->first();

        $seen = [];
        $timeline = $order->statusHistory->reverse()->map(function ($h) use (&$seen) {
            $label = OrderStatus::from($h->to_status)->publicLabel();
            if (isset($seen[$label])) {
                return null;
            }
            $seen[$label] = true;

            return ['label' => $label, 'at' => $h->created_at?->toIso8601String()];
        })->filter()->values();

        return response()->json(['data' => [
            'reference' => $order->reference,
            'company' => $order->company?->name,
            'status' => $order->status->value,
            'status_label' => $order->status->publicLabel(),
            'requested_delivery_date' => $order->requested_delivery_date?->toDateString(),
            'delivered_at' => $order->delivered_at?->toIso8601String(),
            'estimated_arrival' => $trip?->expected_arrival_at?->toIso8601String(),
            'delivery_city' => collect(explode(',', $order->delivery_address))->map('trim')->filter()->last(),
            'timeline' => $timeline,
        ]]);
    }
}
