<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\IncidentStatus;
use App\Enums\IncidentType;
use App\Enums\MaintenanceType;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\Priority;
use App\Enums\Severity;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySequence;
use App\Models\Incident;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\Maintenance\MaintenanceRequestFactory;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Operations\TripStateMachine;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class IncidentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttachmentService $files,
        private readonly MaintenanceRequestFactory $maintenance,
        private readonly NotificationDispatcher $notify,
        private readonly TripStateMachine $states,
    ) {
    }

    /**
     * @param  array{type: string, severity: string, description: string, latitude?: ?float, longitude?: ?float, occurred_at?: ?string}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function report(array $data, ?Trip $trip, ?Vehicle $vehicle, User $by, array $photos = []): Incident
    {
        $vehicle ??= $trip?->vehicle;
        if ($vehicle === null && $trip === null) {
            throw new BusinessRuleException('An incident must relate to a trip or a vehicle.', 'INCIDENT_CONTEXT_REQUIRED', ['vehicle_id' => ['Required.']]);
        }

        $type = IncidentType::from($data['type']);
        $severity = Severity::from($data['severity']);

        return DB::transaction(function () use ($data, $trip, $vehicle, $by, $photos, $type, $severity) {
            $incident = new Incident([
                'trip_id' => $trip?->id, 'vehicle_id' => $vehicle?->id, 'driver_id' => $trip?->driver_id,
                'type' => $type->value, 'severity' => $severity->value, 'description' => $data['description'],
                'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null,
                'occurred_at' => $data['occurred_at'] ?? now(),
            ]);
            $incident->reference = CompanySequence::nextReference('incident', 'INC', $by->company_id);
            $incident->reported_by = $by->id;
            $incident->status = IncidentStatus::Open;
            $incident->save();

            foreach ($photos as $photo) {
                $this->files->store($incident, $photo, 'incident_photo', $by);
            }

            // Breakdowns and serious damage need the workshop.
            if ($vehicle && ($type === IncidentType::Breakdown || ($type === IncidentType::Damage && in_array($severity, [Severity::High, Severity::Critical], true)))) {
                $request = $this->maintenance->open(
                    $vehicle, MaintenanceType::EmergencyRepair, "{$incident->reference}: {$incident->description}",
                    'INCIDENT', $by, $severity === Severity::Critical || $type === IncidentType::Breakdown ? Priority::Urgent : Priority::High,
                );
                $incident->maintenance_request_id = $request->id;
                $incident->save();
            }

            // A breakdown or accident stops the trip: flag it delayed for dispatch.
            if ($trip && $trip->status === TripStatus::InProgress && in_array($type, [IncidentType::Breakdown, IncidentType::Accident, IncidentType::Delay], true)) {
                $this->states->transition($trip, TripStatus::Delayed, $by, "{$type->name}: {$incident->description}");
            }

            $serious = $type === IncidentType::Breakdown || in_array($severity, [Severity::High, Severity::Critical], true);
            $this->notify->send(
                $type === IncidentType::Breakdown ? NotificationEvent::VehicleBreakdown : NotificationEvent::IncidentReported,
                $incident->company_id,
                ($type === IncidentType::Breakdown ? 'Breakdown: ' : 'Incident: ').($vehicle?->registration_number ?? $trip?->reference),
                "{$incident->reference} ({$severity->value}) — {$incident->description}",
                "/app/incidents/{$incident->id}",
                permissions: [Permission::TripsAssign->value, Permission::VehiclesManage->value],
                severity: $serious ? 'danger' : 'warning', exclude: $by,
            );

            $this->audit->log('incident.reported', $incident, new: ['type' => $type->value, 'severity' => $severity->value], actor: $by);

            return $incident;
        });
    }

    public function acknowledge(Incident $incident, User $by): Incident
    {
        if ($incident->status !== IncidentStatus::Open) {
            throw new BusinessRuleException('Only open incidents can be acknowledged.', 'INVALID_STATUS_TRANSITION');
        }
        $incident->status = IncidentStatus::Acknowledged;
        $incident->handled_by = $by->id;
        $incident->acknowledged_at = now();
        $incident->save();
        $this->audit->log('incident.acknowledged', $incident, actor: $by);

        return $incident;
    }

    public function resolve(Incident $incident, User $by, string $notes): Incident
    {
        if ($incident->status === IncidentStatus::Resolved) {
            throw new BusinessRuleException('This incident is already resolved.', 'ALREADY_RESOLVED');
        }
        $incident->status = IncidentStatus::Resolved;
        $incident->handled_by = $by->id;
        $incident->acknowledged_at ??= now();
        $incident->resolved_at = now();
        $incident->resolution_notes = $notes;
        $incident->save();
        $this->audit->log('incident.resolved', $incident, new: ['notes' => $notes], actor: $by);

        return $incident;
    }
}
