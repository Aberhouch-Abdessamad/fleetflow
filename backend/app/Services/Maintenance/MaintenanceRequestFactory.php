<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Enums\MaintenanceType;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\Priority;
use App\Models\CompanySequence;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Audit\AuditLogger;

/**
 * Opens maintenance requests from any source (manual, driver, inspection,
 * incident, preventive schedule). Avoids duplicates: an open request of the
 * same type for the same vehicle is reused.
 */
final class MaintenanceRequestFactory
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationDispatcher $notify,
    ) {
    }

    public function open(
        Vehicle $vehicle,
        MaintenanceType $type,
        string $description,
        string $source,
        ?User $by,
        Priority $priority = Priority::Normal,
        ?int $scheduleId = null,
        bool $reuseOpen = true,
    ): MaintenanceRequest {
        if ($reuseOpen) {
            $existing = MaintenanceRequest::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('maintenance_type', $type->value)
                ->whereIn('status', MaintenanceStatus::openValues())
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $request = new MaintenanceRequest([
            'vehicle_id' => $vehicle->id,
            'maintenance_type' => $type->value,
            'priority' => $priority->value,
            'source' => $source,
            'description' => $description,
            'maintenance_schedule_id' => $scheduleId,
        ]);
        $request->reference = CompanySequence::nextReference('maintenance', 'MNT', $vehicle->company_id);
        $request->status = MaintenanceStatus::Requested;
        $request->requested_by = $by?->id;
        $request->save();

        $this->audit->log('maintenance.requested', $request, new: ['reference' => $request->reference, 'source' => $source], actor: $by);

        $this->notify->send(
            NotificationEvent::MaintenanceRequested, $vehicle->company_id,
            "Maintenance requested for {$vehicle->registration_number}",
            "{$request->reference} ({$type->name}, {$priority->value}): {$description}",
            "/maintenance/requests/{$request->id}",
            permissions: [Permission::MaintenanceManage->value],
            severity: in_array($priority, [Priority::High, Priority::Urgent], true) ? 'warning' : 'info',
            exclude: $by,
        );

        return $request;
    }
}
