<?php

declare(strict_types=1);

namespace App\Enums;

enum MaintenanceType: string
{
    case RegularService = 'REGULAR_SERVICE';
    case OilChange = 'OIL_CHANGE';
    case TireReplacement = 'TIRE_REPLACEMENT';
    case BrakeInspection = 'BRAKE_INSPECTION';
    case EngineRepair = 'ENGINE_REPAIR';
    case EmergencyRepair = 'EMERGENCY_REPAIR';
    case TechnicalInspection = 'TECHNICAL_INSPECTION';
    case Other = 'OTHER';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
