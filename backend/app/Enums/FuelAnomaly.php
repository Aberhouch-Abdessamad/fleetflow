<?php

declare(strict_types=1);

namespace App\Enums;

enum FuelAnomaly: string
{
    case OverCapacity = 'OVER_CAPACITY';
    case FuelTypeMismatch = 'FUEL_TYPE_MISMATCH';
    case HighConsumption = 'HIGH_CONSUMPTION';
    case LowConsumption = 'LOW_CONSUMPTION';
    case PriceOutlier = 'PRICE_OUTLIER';
    case RapidRefill = 'RAPID_REFILL';

    public function label(): string
    {
        return match ($this) {
            self::OverCapacity => 'Quantity exceeds the tank capacity',
            self::FuelTypeMismatch => 'Fuel type differs from the vehicle',
            self::HighConsumption => 'Consumption well above this vehicle’s average',
            self::LowConsumption => 'Consumption well below this vehicle’s average',
            self::PriceOutlier => 'Unit price far from recent company prices',
            self::RapidRefill => 'Refilled shortly after a previous fill',
        };
    }
}
