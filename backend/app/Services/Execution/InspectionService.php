<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\InspectionResult;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\MaintenanceType;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\Priority;
use App\Enums\TripStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySequence;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\InspectionIssue;
use App\Models\InspectionItem;
use App\Models\InspectionTemplate;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\Maintenance\MaintenanceRequestFactory;
use App\Services\MileageService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\VehicleService;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Checklist inspections.
 *
 * Evaluation: all PASS/N.A. → PASSED; only non-critical FAIL → NEEDS_REVIEW;
 * any critical FAIL → FAILED, which blocks the trip, takes the vehicle out
 * of service, opens issues and a maintenance request, and notifies the
 * fleet managers.
 */
final class InspectionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttachmentService $files,
        private readonly MileageService $mileage,
        private readonly VehicleService $vehicles,
        private readonly MaintenanceRequestFactory $maintenance,
        private readonly NotificationDispatcher $notify,
    ) {
    }

    public function templateFor(Vehicle $vehicle, InspectionType $type): ?InspectionTemplate
    {
        return InspectionTemplate::query()->with('items')
            ->where('type', $type->value)->where('is_active', true)
            ->where(fn ($q) => $q->where('vehicle_category_id', $vehicle->vehicle_category_id)->orWhereNull('vehicle_category_id'))
            // A category-specific template wins over a generic one.
            ->orderByRaw('vehicle_category_id IS NULL')->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<array{template_item_id: int, result: string, comment?: ?string, photos?: list<UploadedFile>}>  $results
     */
    public function submit(
        Vehicle $vehicle,
        InspectionType $type,
        array $results,
        User $by,
        ?Trip $trip = null,
        ?int $odometer = null,
        ?string $notes = null,
    ): Inspection {
        $template = $this->templateFor($vehicle, $type)
            ?? throw new BusinessRuleException('No active checklist exists for this inspection type.', 'NO_TEMPLATE');

        $driver = Driver::query()->where('user_id', $by->id)->first();
        $this->assertTripContext($trip, $type, $vehicle, $driver);

        $byItem = collect($results)->keyBy('template_item_id');
        $missing = $template->items->reject(fn ($i) => $byItem->has($i->id));
        if ($missing->isNotEmpty()) {
            throw new BusinessRuleException('Every checklist item must be answered.', 'INCOMPLETE_CHECKLIST', ['items' => $missing->pluck('label')->map(fn ($l) => "Missing: {$l}")->all()]);
        }

        foreach ($template->items as $item) {
            $row = $byItem[$item->id];
            if ($row['result'] === InspectionResult::Fail->value && $item->requires_photo_on_fail && empty($row['photos'])) {
                throw new BusinessRuleException("A photo is required when “{$item->label}” fails.", 'PHOTO_REQUIRED', ['items' => ["Photo required: {$item->label}"]]);
            }
            if ($row['result'] === InspectionResult::Fail->value && blank($row['comment'] ?? null)) {
                throw new BusinessRuleException("Describe the problem with “{$item->label}”.", 'COMMENT_REQUIRED', ['items' => ["Comment required: {$item->label}"]]);
            }
        }

        return DB::transaction(function () use ($vehicle, $type, $template, $byItem, $by, $trip, $odometer, $notes, $driver) {
            if ($odometer !== null) {
                $this->mileage->assertValid($vehicle->refresh(), $odometer);
            }

            $inspection = new Inspection([
                'inspection_template_id' => $template->id, 'type' => $type->value, 'vehicle_id' => $vehicle->id,
                'driver_id' => $driver?->id ?? $trip?->driver_id, 'trip_id' => $trip?->id, 'odometer' => $odometer, 'notes' => $notes,
            ]);
            $inspection->reference = CompanySequence::nextReference('inspection', 'INS', $vehicle->company_id);
            $inspection->performed_by = $by->id;
            $inspection->status = InspectionStatus::Passed;
            $inspection->save();

            $criticalFail = false;
            $minorFail = false;

            foreach ($template->items as $tplItem) {
                $row = $byItem[$tplItem->id];
                $item = new InspectionItem([
                    'inspection_id' => $inspection->id, 'inspection_template_item_id' => $tplItem->id,
                    'label' => $tplItem->label, 'is_critical' => $tplItem->is_critical,
                    'result' => $row['result'], 'comment' => $row['comment'] ?? null,
                ]);
                $item->save();

                foreach ($row['photos'] ?? [] as $photo) {
                    $this->files->store($item, $photo, 'inspection_photo', $by);
                }

                if ($item->result === InspectionResult::Fail) {
                    $tplItem->is_critical ? $criticalFail = true : $minorFail = true;
                    $issue = new InspectionIssue([
                        'inspection_id' => $inspection->id, 'inspection_item_id' => $item->id, 'vehicle_id' => $vehicle->id,
                        'title' => $tplItem->label.($item->comment ? ': '.$item->comment : ''),
                        'severity' => $tplItem->is_critical ? 'CRITICAL' : 'MINOR',
                    ]);
                    $issue->status = 'OPEN';
                    $issue->save();
                }
            }

            $inspection->status = $criticalFail ? InspectionStatus::Failed : ($minorFail ? InspectionStatus::NeedsReview : InspectionStatus::Passed);
            $inspection->save();

            if ($odometer !== null) {
                $this->mileage->record($vehicle, $odometer, 'INSPECTION', $by, $inspection);
            }

            if ($trip) {
                $trip->forceFill([$type === InspectionType::PreTrip ? 'pre_trip_inspection_id' : 'post_trip_inspection_id' => $inspection->id])->save();
            }

            if ($criticalFail) {
                $this->handleCriticalFailure($inspection, $vehicle, $by, $trip);
            } elseif ($minorFail) {
                $this->notify->send(
                    NotificationEvent::InspectionFailed, $vehicle->company_id,
                    "Inspection {$inspection->reference} needs review",
                    "Non-critical items failed on {$vehicle->registration_number}. The vehicle may operate; please review.",
                    "/app/inspections/{$inspection->id}", permissions: [Permission::InspectionsManage->value],
                    severity: 'warning', exclude: $by,
                );
            }

            $this->audit->log('inspection.submitted', $inspection, new: ['status' => $inspection->status->value, 'type' => $type->value], actor: $by);

            return $inspection;
        });
    }

    public function review(Inspection $inspection, User $by, ?string $notes): Inspection
    {
        if ($inspection->status !== InspectionStatus::NeedsReview) {
            throw new BusinessRuleException('Only inspections that need review can be reviewed.', 'NOT_REVIEWABLE');
        }

        $inspection->status = InspectionStatus::Reviewed;
        $inspection->reviewed_by = $by->id;
        $inspection->reviewed_at = now();
        $inspection->review_notes = $notes;
        $inspection->save();

        $this->audit->log('inspection.reviewed', $inspection, new: ['notes' => $notes], actor: $by);

        return $inspection;
    }

    public function resolveIssue(InspectionIssue $issue, User $by, string $notes): InspectionIssue
    {
        if ($issue->status === 'RESOLVED') {
            throw new BusinessRuleException('This issue is already resolved.', 'ALREADY_RESOLVED');
        }

        $issue->status = 'RESOLVED';
        $issue->resolved_by = $by->id;
        $issue->resolved_at = now();
        $issue->resolution_notes = $notes;
        $issue->save();

        $this->audit->log('inspection.issue_resolved', $issue, new: ['notes' => $notes], actor: $by);

        return $issue;
    }

    private function handleCriticalFailure(Inspection $inspection, Vehicle $vehicle, User $by, ?Trip $trip): void
    {
        $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
        // A vehicle that is on a trip stays ON_TRIP until it ends; the trip workflow
        // then leaves it out of service because open critical issues block release.
        if (in_array($locked->status, [VehicleStatus::Available, VehicleStatus::Assigned], true)) {
            $this->vehicles->setOperationalStatus($locked, VehicleStatus::OutOfService, "Critical failure in inspection {$inspection->reference}");
        }

        $failed = $inspection->issues()->where('severity', 'CRITICAL')->pluck('title')->implode('; ');
        $request = $this->maintenance->open(
            $locked, MaintenanceType::EmergencyRepair,
            "Critical inspection failure ({$inspection->reference}): {$failed}",
            'INSPECTION', $by, Priority::Urgent, reuseOpen: false,
        );
        $inspection->issues()->where('severity', 'CRITICAL')->update(['maintenance_request_id' => $request->id]);

        $this->notify->send(
            NotificationEvent::InspectionFailed, $vehicle->company_id,
            "{$vehicle->registration_number} failed inspection",
            "Critical items failed ({$failed}). The vehicle is out of service and {$request->reference} was opened.".($trip ? " Trip {$trip->reference} cannot start." : ''),
            "/app/inspections/{$inspection->id}",
            permissions: [Permission::InspectionsManage->value, Permission::TripsAssign->value],
            severity: 'danger', exclude: $by,
        );
    }

    private function assertTripContext(?Trip $trip, InspectionType $type, Vehicle $vehicle, ?Driver $driver): void
    {
        if ($trip === null) {
            return;
        }

        if ($trip->vehicle_id !== $vehicle->id) {
            throw new BusinessRuleException('The inspected vehicle is not the trip vehicle.', 'WRONG_VEHICLE');
        }

        if ($type === InspectionType::PreTrip && $trip->status !== TripStatus::Accepted) {
            throw new BusinessRuleException('Pre-trip inspections are done after accepting and before starting the trip.', 'INVALID_TRIP_STATE');
        }

        if ($type === InspectionType::PostTrip && ! $trip->status->isRunning()) {
            throw new BusinessRuleException('Post-trip inspections are done at the end of a running trip.', 'INVALID_TRIP_STATE');
        }
    }
}
