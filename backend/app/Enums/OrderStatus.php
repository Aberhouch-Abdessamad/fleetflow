<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'PENDING';
    case Confirmed = 'CONFIRMED';
    case Assigned = 'ASSIGNED';
    case PickedUp = 'PICKED_UP';
    case InTransit = 'IN_TRANSIT';
    case OutForDelivery = 'OUT_FOR_DELIVERY';
    case Delivered = 'DELIVERED';
    case Failed = 'FAILED';
    case Returned = 'RETURNED';
    case Cancelled = 'CANCELLED';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Assigned, self::Pending, self::Cancelled],
            // Back to CONFIRMED when removed from a trip before departure.
            self::Assigned => [self::Confirmed, self::PickedUp, self::InTransit, self::Cancelled],
            self::PickedUp => [self::InTransit, self::OutForDelivery, self::Delivered, self::Failed],
            self::InTransit => [self::OutForDelivery, self::Delivered, self::Failed],
            self::OutForDelivery => [self::Delivered, self::Failed],
            // A failed delivery is either rescheduled or returned to the sender.
            self::Failed => [self::Confirmed, self::Returned],
            self::Delivered, self::Returned, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed], true);
    }

    /** Statuses visible on the public tracking page as the customer-friendly label. */
    public function publicLabel(): string
    {
        return match ($this) {
            self::Pending, self::Confirmed => 'Order received',
            self::Assigned => 'Scheduled for delivery',
            self::PickedUp => 'Picked up',
            self::InTransit => 'In transit',
            self::OutForDelivery => 'Out for delivery',
            self::Delivered => 'Delivered',
            self::Failed => 'Delivery attempt failed',
            self::Returned => 'Returned to sender',
            self::Cancelled => 'Cancelled',
        };
    }
}
