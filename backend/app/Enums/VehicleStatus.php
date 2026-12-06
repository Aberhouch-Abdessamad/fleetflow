<?php

declare(strict_types=1);

namespace App\Enums;

enum VehicleStatus: string
{
    case Available = 'AVAILABLE';
    case Assigned = 'ASSIGNED';
    case OnTrip = 'ON_TRIP';
    case Maintenance = 'MAINTENANCE';
    case OutOfService = 'OUT_OF_SERVICE';
    case Inactive = 'INACTIVE';

    /** Statuses controlled by the trip and maintenance workflows, never set by hand. */
    public function isOperational(): bool
    {
        return in_array($this, [self::Assigned, self::OnTrip, self::Maintenance], true);
    }

    /** Statuses a fleet manager may set manually from this status. */
    /** @return list<self> */
    public function manualTargets(): array
    {
        return match ($this) {
            self::Inactive => [self::Available],
            self::Available => [self::OutOfService, self::Inactive],
            self::OutOfService => [self::Available, self::Inactive],
            default => [],
        };
    }
}
