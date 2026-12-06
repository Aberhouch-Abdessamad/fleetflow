<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\OrderStatus;
use App\Enums\Priority;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySequence;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Notifications\OrderStatusNotification;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Customer orders: the request to move goods. Trips are the operations that
 * carry them out. Every status change is validated and recorded.
 */
final class OrderService
{
    /** Statuses the customer is e-mailed about (when an email is on file). */
    private const CUSTOMER_NOTIFIED = [OrderStatus::Confirmed, OrderStatus::OutForDelivery, OrderStatus::Delivered, OrderStatus::Failed];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{description: string, sku?: ?string, quantity: int, unit_weight_kg?: float}>  $items
     */
    public function create(array $data, array $items, User $by, string $source = Order::SOURCE_STAFF): Order
    {
        return DB::transaction(function () use ($data, $items, $by, $source) {
            $order = new Order($data);
            $order->source = $source;
            $order->reference = CompanySequence::nextReference('order', 'ORD');
            $order->tracking_token = Str::random(40);
            $order->status = OrderStatus::Pending;
            $order->priority = $order->priority ?? Priority::Normal;
            $order->created_by = $by->id;
            $order->save();

            $this->syncItems($order, $items);
            $this->history($order, null, OrderStatus::Pending, $source === Order::SOURCE_PORTAL ? 'Placed by the customer in the portal' : 'Order created', $by);
            $this->audit->log('order.created', $order, new: ['reference' => $order->reference], actor: $by);

            return $order;
        });
    }

    /** @param  list<array<string, mixed>>|null  $items */
    public function update(Order $order, array $data, ?array $items, User $by): Order
    {
        if (! $order->status->isEditable()) {
            throw new BusinessRuleException('Only pending or confirmed orders can be edited.', 'ORDER_LOCKED');
        }

        return DB::transaction(function () use ($order, $data, $items, $by) {
            $original = $order->getAttributes();
            $order->fill($data)->save();
            if ($items !== null) {
                $this->syncItems($order, $items);
            }
            $this->audit->logChanges('order.updated', $order, $original, ['actor_id' => $by->id]);

            return $order;
        });
    }

    public function confirm(Order $order, User $by): Order
    {
        if (blank($order->delivery_address) || (float) $order->cargo_weight_kg <= 0) {
            throw new BusinessRuleException('An order needs a delivery address and a cargo weight before confirmation.', 'ORDER_INCOMPLETE');
        }

        return $this->transition($order, OrderStatus::Confirmed, $by, 'Order confirmed', fn (Order $o) => $o->confirmed_at = now());
    }

    public function cancel(Order $order, User $by, string $reason): Order
    {
        return DB::transaction(function () use ($order, $by, $reason) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            $activeTrip = $order->trips()->whereIn('trips.status', TripStatus::occupyingValues())->first();
            if ($activeTrip && $activeTrip->status->isRunning()) {
                throw new BusinessRuleException("The order is on {$activeTrip->reference}, which is under way.", 'ORDER_IN_TRANSIT');
            }
            if ($activeTrip) {
                throw new BusinessRuleException("Remove the order from {$activeTrip->reference} before cancelling it.", 'ORDER_ON_TRIP');
            }

            return $this->transition($order, OrderStatus::Cancelled, $by, $reason, fn (Order $o) => $o->cancellation_reason = $reason);
        });
    }

    /** After a failed delivery: try again (back to CONFIRMED) or return to sender. */
    public function resolveFailure(Order $order, bool $reschedule, User $by, ?string $note = null): Order
    {
        return $this->transition($order, $reschedule ? OrderStatus::Confirmed : OrderStatus::Returned, $by, $note ?? ($reschedule ? 'Rescheduled after failed delivery' : 'Returned to sender'));
    }

    /**
     * @param  (callable(Order): mixed)|null  $mutate
     */
    public function transition(Order $order, OrderStatus $target, ?User $by, ?string $note = null, ?callable $mutate = null): Order
    {
        $from = $order->status;

        if (! $from->canTransitionTo($target)) {
            throw new BusinessRuleException("An order cannot move from {$from->value} to {$target->value}.", 'INVALID_STATUS_TRANSITION');
        }

        $order->status = $target;
        if ($mutate) {
            $mutate($order);
        }
        $order->save();

        $this->history($order, $from, $target, $note, $by);
        $this->audit->log('order.status_changed', $order, ['status' => $from->value], ['status' => $target->value], array_filter(['note' => $note]), actor: $by);
        $this->notifyCustomer($order, $target);

        return $order;
    }

    private function history(Order $order, ?OrderStatus $from, OrderStatus $to, ?string $note, ?User $by): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id, 'from_status' => $from?->value, 'to_status' => $to->value,
            'note' => $note ? mb_substr($note, 0, 500) : null, 'user_id' => $by?->id,
        ]);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function syncItems(Order $order, array $items): void
    {
        if ($items === []) {
            return;
        }

        $order->items()->delete();
        $weight = 0.0;
        $quantity = 0;

        foreach ($items as $item) {
            $order->items()->save(new OrderItem([
                'description' => $item['description'],
                'sku' => $item['sku'] ?? null,
                'quantity' => (int) $item['quantity'],
                'unit_weight_kg' => (float) ($item['unit_weight_kg'] ?? 0),
            ]));
            $weight += (int) $item['quantity'] * (float) ($item['unit_weight_kg'] ?? 0);
            $quantity += (int) $item['quantity'];
        }

        // Item totals are authoritative when items carry weights.
        if ($weight > 0) {
            $order->cargo_weight_kg = round($weight, 2);
        }
        $order->quantity = $quantity;
        $order->save();
    }

    private function notifyCustomer(Order $order, OrderStatus $status): void
    {
        if (! in_array($status, self::CUSTOMER_NOTIFIED, true)) {
            return;
        }

        $email = $order->customer?->email;
        if (blank($email)) {
            return;
        }

        $send = fn () => Notification::route('mail', $email)->notify(new OrderStatusNotification($order->reference, $status, $order->tracking_token, $order->company?->name ?? ''));
        DB::transactionLevel() > 0 ? DB::afterCommit($send) : $send();
    }
}
