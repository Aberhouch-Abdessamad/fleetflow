<?php

declare(strict_types=1);

namespace App\Enums;

enum DriverStatus: string
{
    case Available = 'AVAILABLE';
    case Assigned = 'ASSIGNED';
    case OnDuty = 'ON_DUTY';
    case OnLeave = 'ON_LEAVE';
    case Suspended = 'SUSPENDED';
    case Inactive = 'INACTIVE';

    public function isOperational(): bool
    {
        return in_array($this, [self::Assigned, self::OnDuty], true);
    }

    /** @return list<self> */
    public function manualTargets(): array
    {
        return match ($this) {
            self::Available => [self::OnLeave, self::Suspended, self::Inactive],
            self::OnLeave => [self::Available, self::Suspended, self::Inactive],
            self::Suspended => [self::Available, self::Inactive],
            self::Inactive => [self::Available],
            default => [],
        };
    }
}
