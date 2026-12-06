<?php

declare(strict_types=1);

namespace App\Enums;

enum ExpenseStatus: string
{
    case Pending = 'PENDING';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Paid = 'PAID';
    case Voided = 'VOIDED';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Approved, self::Rejected, self::Voided],
            self::Approved => [self::Paid, self::Voided],
            self::Paid => [self::Voided],
            self::Rejected, self::Voided => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Statuses that count as real company spending. */
    public static function countedValues(): array
    {
        return [self::Approved->value, self::Paid->value];
    }
}
