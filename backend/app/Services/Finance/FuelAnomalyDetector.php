<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\FuelAnomaly;
use App\Enums\FuelStatus;
use App\Models\FuelRecord;
use App\Models\Vehicle;

/**
 * Flags fuel submissions that deserve a closer look. Flags are advisory:
 * they are stored with the record and shown to reviewers, never auto-rejected.
 */
final class FuelAnomalyDetector
{
    /**
     * Litres per 100 km since the previous full-tank fill, counting every
     * litre added after that fill (partial fills included).
     */
    public function consumption(FuelRecord $record): ?float
    {
        if (! $record->full_tank) {
            return null;
        }

        $previousFull = FuelRecord::query()
            ->where('vehicle_id', $record->vehicle_id)
            ->where('full_tank', true)
            ->where('status', '!=', FuelStatus::Rejected->value)
            ->where('odometer', '<', $record->odometer)
            ->when($record->exists, fn ($q) => $q->whereKeyNot($record->id))
            ->orderByDesc('odometer')
            ->first();

        if ($previousFull === null) {
            return null;
        }

        $distance = $record->odometer - $previousFull->odometer;
        if ($distance <= 0) {
            return null;
        }

        $litres = (float) FuelRecord::query()
            ->where('vehicle_id', $record->vehicle_id)
            ->where('status', '!=', FuelStatus::Rejected->value)
            ->where('odometer', '>', $previousFull->odometer)
            ->where('odometer', '<', $record->odometer)
            ->when($record->exists, fn ($q) => $q->whereKeyNot($record->id))
            ->sum('quantity_l') + (float) $record->quantity_l;

        return round($litres / $distance * 100, 2);
    }

    /** @return list<string> */
    public function detect(FuelRecord $record, Vehicle $vehicle): array
    {
        $cfg = config('fleetflow.fuel_anomaly');
        $flags = [];

        if ($vehicle->tank_capacity_l !== null && (float) $record->quantity_l > (float) $vehicle->tank_capacity_l * 1.02) {
            $flags[] = FuelAnomaly::OverCapacity;
        }

        if ($record->fuel_type !== $vehicle->fuel_type) {
            $flags[] = FuelAnomaly::FuelTypeMismatch;
        }

        if ($record->consumption_l_100km !== null) {
            $history = FuelRecord::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('status', FuelStatus::Approved->value)
                ->whereNotNull('consumption_l_100km')
                ->when($record->exists, fn ($q) => $q->whereKeyNot($record->id))
                ->latest('filled_at')->limit(10)->pluck('consumption_l_100km')
                ->map(fn ($v) => (float) $v);

            if ($history->count() >= 3) {
                $avg = $history->avg();
                $tolerance = $cfg['consumption_tolerance_pct'] / 100;
                $value = (float) $record->consumption_l_100km;
                if ($value > $avg * (1 + $tolerance)) {
                    $flags[] = FuelAnomaly::HighConsumption;
                } elseif ($value < $avg * (1 - $tolerance)) {
                    $flags[] = FuelAnomaly::LowConsumption;
                }
            }
        }

        $prices = FuelRecord::query()
            ->where('fuel_type', $record->fuel_type)
            ->where('status', FuelStatus::Approved->value)
            ->where('filled_at', '>=', now()->subDays(30))
            ->when($record->exists, fn ($q) => $q->whereKeyNot($record->id))
            ->pluck('unit_price')->map(fn ($v) => (float) $v)->sort()->values();

        if ($prices->count() >= 3) {
            $median = $prices->median();
            if ($median > 0 && abs((float) $record->unit_price - $median) / $median > $cfg['price_tolerance_pct'] / 100) {
                $flags[] = FuelAnomaly::PriceOutlier;
            }
        }

        $recent = FuelRecord::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('status', '!=', FuelStatus::Rejected->value)
            ->when($record->exists, fn ($q) => $q->whereKeyNot($record->id))
            ->whereBetween('filled_at', [$record->filled_at->copy()->subHours($cfg['rapid_refill_hours']), $record->filled_at])
            ->exists();
        if ($recent) {
            $flags[] = FuelAnomaly::RapidRefill;
        }

        return array_map(fn (FuelAnomaly $f) => $f->value, $flags);
    }
}
