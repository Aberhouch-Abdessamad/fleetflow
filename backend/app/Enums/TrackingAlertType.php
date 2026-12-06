<?php

declare(strict_types=1);

namespace App\Enums;

enum TrackingAlertType: string
{
    case Speeding = 'SPEEDING';
    case SignalLoss = 'SIGNAL_LOSS';
    case UnexpectedStop = 'UNEXPECTED_STOP';
    case RouteDeviation = 'ROUTE_DEVIATION';
    case GeofenceEnter = 'GEOFENCE_ENTER';
    case GeofenceExit = 'GEOFENCE_EXIT';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
