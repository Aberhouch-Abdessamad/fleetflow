<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Operations;

use App\Enums\OrderStatus;
use App\Enums\Priority;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\OrderRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Rules\TenantRule;
use App\Services\Operations\OrderService;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private const DETAIL = ['customer', 'items', 'statusHistory.user:id,name', 'trips', 'deliveries.evidence', 'deliveries.recorder:id,name'];

    public function __construct(private readonly OrderService $orders)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Order::class);

        $request->validate([
            'status' => ['nullable', 'string'],
            'customer_id' => ['nullable', 'integer', TenantRule::exists('customers')],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'plannable' => ['nullable', 'boolean'],
        ]);

        $statuses = array_filter(explode(',', (string) $request->query('status', '')));

        $query = Order::query()->with('customer')
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($request->boolean('plannable'), fn ($q) => $q->where('status', OrderStatus::Confirmed->value))
            ->when($request->query('customer_id'), fn ($q, $id) => $q->where('customer_id', $id))
            ->when($request->query('priority'), fn ($q, $p) => $q->where('priority', $p))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('requested_delivery_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('requested_delivery_date', '<=', $d));

        return OrderResource::collection(ListQuery::paginate($query, $request,
            searchable: ['reference', 'delivery_address', 'package_description'],
            sortable: ['reference', 'requested_delivery_date', 'status', 'priority', 'created_at', 'cargo_weight_kg'],
        ));
    }

    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Order::class);
        $counts = Order::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json(['data' => collect(OrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)])]);
    }

    public function store(OrderRequest $request): OrderResource
    {
        $this->authorize('create', Order::class);

        return new OrderResource($this->orders->create($request->orderData(), $request->items() ?? [], $request->user())->load(self::DETAIL));
    }

    public function show(Order $order): OrderResource
    {
        $this->authorize('view', $order);

        return new OrderResource($order->load(self::DETAIL));
    }

    public function update(OrderRequest $request, Order $order): OrderResource
    {
        $this->authorize('update', $order);

        return new OrderResource($this->orders->update($order, $request->orderData(), $request->items(), $request->user())->load(self::DETAIL));
    }

    public function confirm(Request $request, Order $order): OrderResource
    {
        $this->authorize('update', $order);

        return new OrderResource($this->orders->confirm($order, $request->user())->load(self::DETAIL));
    }

    public function cancel(ReasonRequest $request, Order $order): OrderResource
    {
        $this->authorize('update', $order);

        return new OrderResource($this->orders->cancel($order, $request->user(), $request->validated('reason'))->load(self::DETAIL));
    }

    public function resolveFailure(Request $request, Order $order): OrderResource
    {
        $this->authorize('update', $order);
        $data = $request->validate(['action' => ['required', Rule::in(['reschedule', 'return'])], 'note' => ['nullable', 'string', 'max:500']]);

        return new OrderResource($this->orders->resolveFailure($order, $data['action'] === 'reschedule', $request->user(), $data['note'] ?? null)->load(self::DETAIL));
    }
}
