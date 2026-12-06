<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DriverStatus;
use App\Enums\VehicleStatus;
use App\Models\CompanySetting;
use App\Models\Driver;
use App\Models\Incident;
use App\Models\InspectionIssue;
use App\Models\MaintenanceSchedule;
use App\Models\Vehicle;

/**
 * Single place that decides whether a vehicle or driver may be activated or
 * assigned. Returns human-readable blockers; an empty list means "eligible".
 */
final class FleetEligibilityService
{
    public function __construct(private readonly DocumentService $documents)
    {
    }

    /** @return list<string> */
    public function vehicleActivationBlockers(Vehicle $vehicle): array
    {
        return [...$this->documentBlockers($vehicle), ...$this->extraVehicleBlockers($vehicle)];
    }

    /** @return list<string> */
    public function vehicleAssignmentBlockers(Vehicle $vehicle): array
    {
        $blockers = [];

        // A vehicle busy on another trip can still be booked for a later, non-overlapping one.
        if (! in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Assigned, VehicleStatus::OnTrip], true)) {
            $blockers[] = match ($vehicle->status) {
                VehicleStatus::Maintenance => 'Vehicle is under maintenance',
                VehicleStatus::OutOfService => 'Vehicle is out of service',
                VehicleStatus::Inactive => 'Vehicle is inactive',
                default => 'Vehicle is not available',
            };
        }

        array_push($blockers, ...$this->documentBlockers($vehicle));
        array_push($blockers, ...$this->extraVehicleBlockers($vehicle));

        return $blockers;
    }

    /** @return list<string> */
    public function driverApprovalBlockers(Driver $driver): array
    {
        $blockers = [];

        if (! $driver->licenseValid()) {
            $blockers[] = 'Driving licence has expired';
        }

        array_push($blockers, ...$this->documents->mandatoryProblems($driver));

        return $blockers;
    }

    /** @return list<string> */
    public function driverAssignmentBlockers(Driver $driver): array
    {
        $blockers = [];

        if (! $driver->isApproved()) {
            $blockers[] = 'Driver has not been approved';
        }

        if (! in_array($driver->status, [DriverStatus::Available, DriverStatus::Assigned, DriverStatus::OnDuty], true)) {
            $blockers[] = match ($driver->status) {
                DriverStatus::Suspended => 'Driver is suspended',
                DriverStatus::OnLeave => 'Driver is on leave',
                DriverStatus::Inactive => 'Driver is inactive',
                default => 'Driver is not available',
            };
        }

        // An expired licence always blocks, whatever the document policy.
        if (! $driver->licenseValid()) {
            $blockers[] = 'Driving licence has expired';
        }

        if ($this->blocksOnDocuments($driver->company_id)) {
            array_push($blockers, ...$this->documents->mandatoryProblems($driver));
        }

        return array_values(array_unique($blockers));
    }

    /** @return list<string> */
    private function documentBlockers(Vehicle $vehicle): array
    {
        return $this->blocksOnDocuments($vehicle->company_id) ? $this->documents->mandatoryProblems($vehicle) : [];
    }

    /**
     * Open critical inspection issues, and overdue preventive maintenance when
     * the company's maintenance rules block assignment.
     *
     * @return list<string>
     */
    private function extraVehicleBlockers(Vehicle $vehicle): array
    {
        $blockers = $this->openDefects($vehicle);

        $rules = CompanySetting::query()->withoutGlobalScopes()->where('company_id', $vehicle->company_id)->value('maintenance_rules');
        $rules = is_string($rules) ? json_decode($rules, true) : ($rules ?? []);

        if ($rules['block_assignment_when_overdue'] ?? true) {
            $overdue = MaintenanceSchedule::query()
                ->where('vehicle_id', $vehicle->id)->where('is_active', true)
                ->where(fn ($q) => $q->whereDate('next_due_on', '<', today())->orWhere('next_due_km', '<=', $vehicle->current_mileage))
                ->get();
            foreach ($overdue as $schedule) {
                $blockers[] = 'Preventive maintenance overdue: '.ucwords(strtolower(str_replace('_', ' ', $schedule->maintenance_type->value)));
            }
        }

        return $blockers;
    }

    /**
     * Unresolved safety defects: critical inspection issues and breakdown
     * incidents. A vehicle with defects must not leave the yard.
     *
     * @return list<string>
     */
    public function openDefects(Vehicle $vehicle): array
    {
        $issues = InspectionIssue::query()
            ->where('vehicle_id', $vehicle->id)->where('status', 'OPEN')->where('severity', 'CRITICAL')
            ->pluck('title')->map(fn ($t) => "Open critical inspection issue: {$t}");

        $breakdowns = Incident::query()
            ->where('vehicle_id', $vehicle->id)->where('type', 'BREAKDOWN')->where('status', '!=', 'RESOLVED')
            ->pluck('reference')->map(fn ($r) => "Unresolved breakdown {$r}");

        return [...$issues, ...$breakdowns];
    }

    private function blocksOnDocuments(int $companyId): bool
    {
        return (bool) (CompanySetting::query()->withoutGlobalScopes()->where('company_id', $companyId)->value('block_assignment_on_expired_documents') ?? true);
    }
}
