<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Portal;

use App\Enums\DeliveryStatus;
use App\Enums\NotificationEvent;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\StopStatus;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalOrderRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\Attachment;
use App\Models\CustomerAddress;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\TrackingLocation;
use App\Models\Trip;
use App\Models\TripStop;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Operations\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Orders as the customer sees them. Every query is limited to the signed-in
 * user's customer; internal notes, driver contact details and other
 * customers' data never leave this controller.
 */
class PortalOrderController extends Controller
{
    private const OPEN = ['PENDING', 'CONFIRMED', 'ASSIGNED', 'PICKED_UP', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'];

    public function __construct(private readonly OrderService $orders, private readonly NotificationDispatcher $notify)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['open', 'delivered', 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = $this->query($request)
            ->when(($data['scope'] ?? 'all') === 'open', fn ($q) => $q->whereIn('status', self::OPEN))
            ->when(($data['scope'] ?? 'all') === 'delivered', fn ($q) => $q->whereIn('status', ['DELIVERED', 'FAILED', 'RETURNED', 'CANCELLED']))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%{$s}%")->orWhere('delivery_address', 'like', "%{$s}%")->orWhere('package_description', 'like', "%{$s}%")))
            ->latest()
            ->paginate(15);

        return response()->json([
            'data' => collect($page->items())->map(fn (Order $o) => $this->summary($o)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    /** Counts for the portal home page. */
    public function stats(Request $request): JsonResponse
    {
        $base = $this->query($request);
        $byStatus = (clone $base)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')
            ->mapWithKeys(fn ($c, $s) => [$s instanceof \BackedEnum ? $s->value : $s => (int) $c]);

        return response()->json(['data' => [
            'open' => collect(self::OPEN)->sum(fn ($s) => $byStatus[$s] ?? 0),
            'awaiting_confirmation' => (int) ($byStatus['PENDING'] ?? 0),
            'on_the_way' => (int) (($byStatus['PICKED_UP'] ?? 0) + ($byStatus['IN_TRANSIT'] ?? 0) + ($byStatus['OUT_FOR_DELIVERY'] ?? 0)),
            'delivered_30d' => (clone $base)->where('status', OrderStatus::Delivered->value)->where('delivered_at', '>=', now()->subDays(30))->count(),
            'total' => (int) $byStatus->sum(),
        ]]);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $model = $this->query($request)->with(['items', 'statusHistory'])->findOrFail($order);

        return response()->json(['data' => $this->detail($model)]);
    }

    public function store(PortalOrderRequest $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validated();

        $pickup = isset($v['pickup_address_id']) ? CustomerAddress::query()->findOrFail($v['pickup_address_id']) : null;
        $delivery = isset($v['delivery_address_id']) ? CustomerAddress::query()->findOrFail($v['delivery_address_id']) : null;

        $order = $this->orders->create([
            'customer_id' => $user->customer_id,
            'delivery_address_id' => $delivery?->id,
            'pickup_address' => $pickup?->fullAddress() ?? $v['pickup_address'],
            'pickup_latitude' => $pickup?->latitude,
            'pickup_longitude' => $pickup?->longitude,
            'delivery_address' => $delivery?->fullAddress() ?? $v['delivery_address'],
            'delivery_latitude' => $delivery?->latitude,
            'delivery_longitude' => $delivery?->longitude,
            'delivery_contact_name' => $v['delivery_contact_name'] ?? $delivery?->contact_name,
            'delivery_contact_phone' => $v['delivery_contact_phone'] ?? $delivery?->contact_phone,
            'package_description' => $v['package_description'],
            'cargo_weight_kg' => $v['cargo_weight_kg'],
            'quantity' => $v['quantity'],
            'requested_delivery_date' => $v['requested_delivery_date'] ?? null,
            'special_instructions' => trim(implode("\n", array_filter([$v['special_instructions'] ?? null, $delivery?->instructions]))) ?: null,
        ], array_values($v['items'] ?? []), $user, Order::SOURCE_PORTAL);

        $customer = $user->customer()->first();
        $this->notify->send(
            NotificationEvent::OrderRequested, $order->company_id,
            "New order {$order->reference} from {$customer?->name}",
            "{$order->package_description} · {$order->cargo_weight_kg} kg to {$order->delivery_address}",
            "/app/orders/{$order->id}", permissions: [Permission::OrdersManage->value],
        );

        return response()->json(['data' => $this->detail($order->fresh(['items', 'statusHistory']))], 201);
    }

    /** Customers may withdraw an order until it is placed on a trip. */
    public function cancel(ReasonRequest $request, int $order): JsonResponse
    {
        $model = $this->query($request)->findOrFail($order);
        if (! in_array($model->status, [OrderStatus::Pending, OrderStatus::Confirmed], true)) {
            throw new BusinessRuleException('This order is already planned for delivery. Contact us to change it.', 'ORDER_NOT_CANCELLABLE');
        }

        $this->orders->cancel($model, $request->user(), 'Cancelled by customer: '.$request->validated('reason'));

        return response()->json(['data' => $this->detail($model->fresh(['items', 'statusHistory']))]);
    }

    /** Delivery photo or signature, only for this customer's own order. */
    public function evidence(Request $request, int $order, int $attachment): StreamedResponse
    {
        $model = $this->query($request)->findOrFail($order);
        $deliveryIds = Delivery::query()->where('order_id', $model->id)->pluck('id');

        $file = Attachment::query()
            ->where('attachable_type', (new Delivery())->getMorphClass())
            ->whereIn('attachable_id', $deliveryIds)
            ->whereIn('collection', ['delivery_evidence', 'signature'])
            ->findOrFail($attachment);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->response($file->path, $file->original_name, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Order> */
    private function query(Request $request)
    {
        return Order::query()->where('customer_id', $request->user()->customer_id);
    }

    /** @return array<string, mixed> */
    private function summary(Order $o): array
    {
        return [
            'id' => $o->id,
            'reference' => $o->reference,
            'status' => $o->status->value,
            'status_label' => $o->status->publicLabel(),
            'pickup_address' => $o->pickup_address,
            'delivery_address' => $o->delivery_address,
            'package_description' => $o->package_description,
            'cargo_weight_kg' => (float) $o->cargo_weight_kg,
            'quantity' => $o->quantity,
            'requested_delivery_date' => $o->requested_delivery_date?->toDateString(),
            'delivered_at' => $o->delivered_at?->toIso8601String(),
            'created_at' => $o->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Order $o): array
    {
        $seen = [];
        $timeline = $o->statusHistory->sortBy('id')->map(function ($h) use (&$seen) {
            $label = OrderStatus::from($h->to_status instanceof \BackedEnum ? $h->to_status->value : $h->to_status)->publicLabel();
            if (isset($seen[$label])) {
                return null;
            }
            $seen[$label] = true;

            return ['label' => $label, 'at' => $h->created_at?->toIso8601String()];
        })->filter()->values();

        $trip = Trip::query()->with(['driver:id,full_name', 'vehicle:id,registration_number'])
            ->whereHas('orders', fn ($q) => $q->where('orders.id', $o->id))
            ->whereIn('status', TripStatus::occupyingValues())
            ->latest('id')->first();
        $running = $trip && in_array($trip->status, [TripStatus::InProgress, TripStatus::Delayed], true);
        $open = in_array($o->status->value, self::OPEN, true);

        $live = null;
        if ($running && $open) {
            $point = TrackingLocation::query()->where('trip_id', $trip->id)->latest('recorded_at')->first();
            $myStop = TripStop::query()->where('trip_id', $trip->id)->where('order_id', $o->id)->where('type', 'DELIVERY')->first();
            $live = [
                'position' => $point ? ['latitude' => $point->latitude, 'longitude' => $point->longitude, 'recorded_at' => $point->recorded_at?->toIso8601String(), 'is_demo' => $point->is_demo] : null,
                'stops_before' => $myStop ? TripStop::query()->where('trip_id', $trip->id)->where('sequence', '<', $myStop->sequence)
                    ->whereNotIn('status', [StopStatus::Completed->value, StopStatus::Skipped->value])->count() : null,
                'destination' => $o->delivery_latitude !== null ? ['latitude' => (float) $o->delivery_latitude, 'longitude' => (float) $o->delivery_longitude] : null,
            ];
        }

        $deliveries = Delivery::query()->with('evidence')->where('order_id', $o->id)
            ->whereIn('status', [DeliveryStatus::Delivered->value, DeliveryStatus::Failed->value])->latest('recorded_at')->get();

        return [
            ...$this->summary($o),
            'source' => $o->source,
            'delivery_contact_name' => $o->delivery_contact_name,
            'delivery_contact_phone' => $o->delivery_contact_phone,
            'special_instructions' => $o->special_instructions,
            'failure_reason' => $o->failure_reason,
            'cancellation_reason' => $o->cancellation_reason,
            'can_cancel' => in_array($o->status, [OrderStatus::Pending, OrderStatus::Confirmed], true),
            'items' => $o->items->map(fn ($i) => ['description' => $i->description, 'sku' => $i->sku, 'quantity' => $i->quantity]),
            'timeline' => $timeline,
            'delivery' => $trip && $open ? [
                'scheduled_departure' => $trip->planned_departure_at?->toIso8601String(),
                'estimated_arrival' => $trip->expected_arrival_at?->toIso8601String(),
                'driver_first_name' => $trip->driver ? explode(' ', trim($trip->driver->full_name))[0] : null,
                'vehicle' => $trip->vehicle?->registration_number,
                'is_running' => $running,
            ] : null,
            'live' => $live,
            'proof' => $deliveries->map(fn (Delivery $d) => [
                'status' => $d->status->value,
                'recipient_name' => $d->recipient_name,
                'failure_reason' => $d->failure_reason,
                'recorded_at' => $d->recorded_at?->toIso8601String(),
                'files' => $d->evidence->map(fn (Attachment $a) => [
                    'id' => $a->id, 'kind' => $a->collection === 'signature' ? 'signature' : 'photo', 'name' => $a->original_name,
                    'is_image' => str_starts_with((string) $a->mime_type, 'image/'),
                    'url' => "/portal/orders/{$o->id}/evidence/{$a->id}",
                ]),
            ]),
        ];
    }
}
