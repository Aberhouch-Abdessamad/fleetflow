<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\OdometerReading;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only way to change a vehicle's mileage. Readings must never decrease,
 * and implausible jumps are rejected as probable typos.
 */
final class MileageService
{
    public function record(
        Vehicle $vehicle,
        int $reading,
        string $source,
        ?User $by = null,
        ?Model $sourceModel = null,
        ?Carbon $at = null,
    ): OdometerReading {
        return DB::transaction(function () use ($vehicle, $reading, $source, $by, $sourceModel, $at) {
            /** @var Vehicle $locked */
            $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $this->assertValid($locked, $reading);

            $entry = new OdometerReading([
                'vehicle_id' => $locked->id,
                'reading' => $reading,
                'source' => $source,
                'recorded_by' => $by?->id,
                'recorded_at' => $at ?? now(),
            ]);
            if ($sourceModel) {
                $entry->sourceable()->associate($sourceModel);
            }
            $entry->save();

            if ($reading > $locked->current_mileage) {
                $locked->forceFill(['current_mileage' => $reading])->save();
                $vehicle->setRawAttributes($locked->getAttributes(), true);
            }

            return $entry;
        });
    }

    public function assertValid(Vehicle $vehicle, int $reading): void
    {
        if ($reading < $vehicle->current_mileage) {
            throw new BusinessRuleException(
                "The odometer reading ({$reading}) is lower than the vehicle's recorded mileage ({$vehicle->current_mileage}).",
                'MILEAGE_REGRESSION',
                ['odometer' => ['Mileage cannot go backwards.']],
            );
        }

        $maxJump = (int) config('fleetflow.max_odometer_jump');

        if ($vehicle->current_mileage > 0 && $reading - $vehicle->current_mileage > $maxJump) {
            throw new BusinessRuleException(
                "The reading is more than {$maxJump} above the recorded mileage. Check the value.",
                'MILEAGE_IMPLAUSIBLE',
                ['odometer' => ['This reading looks implausible.']],
            );
        }
    }
}
