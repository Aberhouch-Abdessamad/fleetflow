<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\VehicleStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class VehicleService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MileageService $mileage,
        private readonly FleetEligibilityService $eligibility,
    ) {
    }

    /** New vehicles start INACTIVE until their documents are in order and they are activated. */
    public function create(array $data, User $by): Vehicle
    {
        return DB::transaction(function () use ($data, $by) {
            $initial = (int) ($data['current_mileage'] ?? 0);
            unset($data['current_mileage']); // mileage changes go through MileageService

            $vehicle = new Vehicle($data);
            $vehicle->registration_number = $this->normaliseRegistration($data['registration_number']);
            $vehicle->vin = isset($data['vin']) ? strtoupper((string) $data['vin']) : null;
            $vehicle->status = VehicleStatus::Inactive;
            $vehicle->current_mileage = 0;
            $vehicle->save();

            if ($initial > 0) {
                $this->mileage->record($vehicle, $initial, 'INITIAL', $by);
            }

            $this->audit->log('vehicle.created', $vehicle, new: $vehicle->only(['registration_number', 'name', 'vehicle_category_id']), actor: $by);

            return $vehicle->refresh();
        });
    }

    public function update(Vehicle $vehicle, array $data, User $by): Vehicle
    {
        $original = $vehicle->getAttributes();
        unset($data['current_mileage']); // mileage changes go through MileageService

        $vehicle->fill($data);
        if (isset($data['registration_number'])) {
            $vehicle->registration_number = $this->normaliseRegistration($data['registration_number']);
        }
        if (array_key_exists('vin', $data)) {
            $vehicle->vin = $data['vin'] ? strtoupper((string) $data['vin']) : null;
        }

        if ($vehicle->isDirty('vehicle_category_id') && $vehicle->status->isOperational()) {
            throw new BusinessRuleException('The category cannot change while the vehicle is assigned, on a trip or in maintenance.', 'VEHICLE_BUSY');
        }

        $vehicle->save();
        $this->audit->logChanges('vehicle.updated', $vehicle, $original);

        return $vehicle;
    }

    /** Manual status changes by a fleet manager (activation, out of service, deactivation). */
    public function changeStatus(Vehicle $vehicle, VehicleStatus $target, User $by, ?string $reason = null): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $target, $by, $reason) {
            /** @var Vehicle $locked */
            $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $from = $locked->status;

            if (! in_array($target, $from->manualTargets(), true)) {
                throw new BusinessRuleException(
                    "A vehicle cannot be changed from {$from->value} to {$target->value} manually.",
                    'INVALID_STATUS_TRANSITION',
                );
            }

            if ($target === VehicleStatus::Available) {
                $blockers = $this->eligibility->vehicleActivationBlockers($locked);
                if ($blockers !== []) {
                    throw new BusinessRuleException('The vehicle cannot be made available yet.', 'VEHICLE_NOT_READY', ['status' => $blockers]);
                }
                $locked->activated_at ??= now();
            }

            $locked->status = $target;
            $locked->save();

            $this->audit->log('vehicle.status_changed', $locked, ['status' => $from->value], ['status' => $target->value], array_filter(['reason' => $reason]), actor: $by);

            return $locked;
        });
    }

    /**
     * Operational status changes made by the trip and maintenance workflows.
     * Callers hold the row lock and have already validated the transition.
     */
    public function setOperationalStatus(Vehicle $vehicle, VehicleStatus $status, string $reason): void
    {
        $from = $vehicle->status;
        if ($from === $status) {
            return;
        }
        $vehicle->status = $status;
        $vehicle->save();
        $this->audit->log('vehicle.status_changed', $vehicle, ['status' => $from->value], ['status' => $status->value], ['reason' => $reason]);
    }

    public function delete(Vehicle $vehicle, User $by): void
    {
        if ($vehicle->status->isOperational()) {
            throw new BusinessRuleException('A vehicle that is assigned, on a trip or in maintenance cannot be removed.', 'VEHICLE_BUSY');
        }

        if ($this->hasHistory($vehicle)) {
            throw new BusinessRuleException('This vehicle has trip history. Deactivate it instead of deleting it.', 'VEHICLE_HAS_HISTORY');
        }

        $this->audit->log('vehicle.deleted', $vehicle, old: $vehicle->only(['registration_number', 'name']), actor: $by);
        $vehicle->delete();
    }

    private function hasHistory(Vehicle $vehicle): bool
    {
        return DB::table('trips')->where('vehicle_id', $vehicle->id)->exists();
    }

    private function normaliseRegistration(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim($value)) ?? $value);
    }
}
