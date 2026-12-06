<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use App\Enums\ExpenseStatus;
use App\Enums\IncidentStatus;
use App\Enums\MaintenanceStatus;
use App\Enums\MaintenanceType;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\Priority;
use App\Enums\TripStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySetting;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Incident;
use App\Models\InspectionIssue;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceSchedule;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\Finance\ExpenseService;
use App\Services\MileageService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Operations\ResourceStatusSync;
use App\Services\VehicleService;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Maintenance workflow:
 *   REQUESTED → APPROVED → IN_PROGRESS → COMPLETED  (or REJECTED / CANCELLED)
 * Starting work takes the vehicle off the road (MAINTENANCE); completing it
 * records costs, mileage and parts, books the expense, restarts preventive
 * schedules, resolves linked defects and releases the vehicle.
 */
final class MaintenanceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MaintenanceRequestFactory $factory,
        private readonly MaintenanceScheduleService $schedules,
        private readonly MileageService $mileage,
        private readonly AttachmentService $files,
        private readonly ExpenseService $expenses,
        private readonly VehicleService $vehicles,
        private readonly ResourceStatusSync $sync,
        private readonly NotificationDispatcher $notify,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function request(Vehicle $vehicle, array $data, User $by, string $source = 'MANUAL'): MaintenanceRequest
    {
        return DB::transaction(function () use ($vehicle, $data, $by, $source) {
            $request = $this->factory->open(
                $vehicle, MaintenanceType::from($data['maintenance_type']), $data['description'], $source, $by,
                Priority::from($data['priority'] ?? Priority::Normal->value), reuseOpen: false,
            );
            $planning = array_intersect_key($data, array_flip(['workshop_id', 'assigned_mechanic', 'scheduled_date']));
            if ($planning !== []) {
                $request->fill($planning)->save();
            }

            return $request;
        });
    }

    /** @param array<string, mixed> $data */
    public function plan(MaintenanceRequest $request, array $data, User $by): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $data, $by) {
            $locked = $this->lock($request);
            if (! in_array($locked->status, [MaintenanceStatus::Requested, MaintenanceStatus::Approved, MaintenanceStatus::InProgress], true)) {
                throw new BusinessRuleException('Closed requests cannot be changed.', 'MAINTENANCE_CLOSED');
            }
            $original = $locked->getAttributes();
            $locked->fill(array_intersect_key($data, array_flip(['workshop_id', 'assigned_mechanic', 'scheduled_date', 'priority', 'description'])))->save();
            $this->audit->logChanges('maintenance.updated', $locked, $original, ['by' => $by->id]);

            return $locked;
        });
    }

    /** @param array<string, mixed> $planning */
    public function approve(MaintenanceRequest $request, User $by, array $planning = []): MaintenanceRequest
    {
        return $this->transition($request, MaintenanceStatus::Approved, $by, null, function (MaintenanceRequest $r) use ($by, $planning) {
            $r->fill(array_intersect_key($planning, array_flip(['workshop_id', 'assigned_mechanic', 'scheduled_date'])));
            $r->reviewed_by = $by->id;
            $r->reviewed_at = now();
        });
    }

    public function reject(MaintenanceRequest $request, User $by, string $reason): MaintenanceRequest
    {
        return $this->transition($request, MaintenanceStatus::Rejected, $by, $reason, function (MaintenanceRequest $r) use ($by, $reason) {
            $r->reviewed_by = $by->id;
            $r->reviewed_at = now();
            $r->rejection_reason = $reason;
        });
    }

    public function cancel(MaintenanceRequest $request, User $by, string $reason): MaintenanceRequest
    {
        return $this->transition($request, MaintenanceStatus::Cancelled, $by, $reason, function (MaintenanceRequest $r) use ($reason) {
            $r->rejection_reason = $reason;
        });
    }

    /** Take the vehicle off the road. Refused while it has trips planned or running. */
    public function start(MaintenanceRequest $request, User $by): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $by) {
            $locked = $this->lock($request);
            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($locked->vehicle_id);

            $trips = Trip::query()->where('vehicle_id', $vehicle->id)->whereIn('status', TripStatus::occupyingValues())->pluck('reference');
            if ($trips->isNotEmpty()) {
                throw new BusinessRuleException(
                    "{$vehicle->registration_number} is assigned to ".$trips->implode(', ').'. Reassign or finish those trips before starting maintenance.',
                    'VEHICLE_HAS_TRIPS',
                );
            }
            if ($vehicle->status === VehicleStatus::Inactive) {
                throw new BusinessRuleException('Activate the vehicle before starting maintenance.', 'VEHICLE_INACTIVE');
            }

            $result = $this->transition($locked, MaintenanceStatus::InProgress, $by, null, fn (MaintenanceRequest $r) => $r->started_at = now());
            $this->vehicles->setOperationalStatus($vehicle, VehicleStatus::Maintenance, "Maintenance {$locked->reference} started");

            return $result;
        });
    }

    /**
     * @param  array{performed_on?: string, odometer: int, mechanic?: ?string, workshop_id?: ?int, labor_cost?: float, invoice_number?: ?string, notes?: ?string, parts?: list<array{name: string, part_number?: ?string, quantity: float, unit_cost: float}>}  $data
     * @param  list<UploadedFile>  $invoices
     */
    public function complete(MaintenanceRequest $request, array $data, User $by, array $invoices = []): MaintenanceRecord
    {
        $record = DB::transaction(function () use ($request, $data, $by, $invoices) {
            $locked = $this->lock($request);
            if ($locked->status !== MaintenanceStatus::InProgress) {
                throw new BusinessRuleException('Only maintenance in progress can be completed.', 'INVALID_TRANSITION');
            }
            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($locked->vehicle_id);
            $performedOn = isset($data['performed_on']) ? Carbon::parse($data['performed_on']) : today();
            $odometer = (int) $data['odometer'];
            $this->mileage->assertValid($vehicle, $odometer);

            $parts = collect($data['parts'] ?? [])->map(fn (array $p) => [
                'name' => $p['name'], 'part_number' => $p['part_number'] ?? null,
                'quantity' => round((float) $p['quantity'], 2), 'unit_cost' => round((float) $p['unit_cost'], 2),
                'total_cost' => round((float) $p['quantity'] * (float) $p['unit_cost'], 2),
            ]);
            $labor = round((float) ($data['labor_cost'] ?? 0), 2);
            $partsCost = round((float) $parts->sum('total_cost'), 2);

            $record = new MaintenanceRecord([
                'maintenance_request_id' => $locked->id, 'vehicle_id' => $vehicle->id,
                'maintenance_type' => $locked->maintenance_type->value, 'description' => $locked->description,
                'scheduled_date' => $locked->scheduled_date, 'performed_on' => $performedOn->toDateString(),
                'odometer' => $odometer, 'mechanic' => $data['mechanic'] ?? $locked->assigned_mechanic,
                'workshop_id' => $data['workshop_id'] ?? $locked->workshop_id,
                'labor_cost' => $labor, 'parts_cost' => $partsCost, 'total_cost' => $labor + $partsCost,
                'currency' => CompanySetting::query()->value('currency') ?? config('fleetflow.company_defaults.currency'),
                'invoice_number' => $data['invoice_number'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            $record->recorded_by = $by->id;
            $record->save();
            foreach ($parts as $part) {
                $record->parts()->create($part);
            }
            foreach ($invoices as $file) {
                $this->files->store($record, $file, 'invoice', $by);
            }

            $this->mileage->record($vehicle, $odometer, 'MAINTENANCE', $by, $record, $performedOn->copy()->setTimeFrom(now()));

            $locked->status = MaintenanceStatus::Completed;
            $locked->completed_at = now();
            $locked->save();

            // Costs go to accounting for approval by someone else.
            if ($record->total_cost > 0) {
                $expense = new Expense([
                    'expense_category_id' => ExpenseCategory::forCode(ExpenseCategory::MAINTENANCE)->id,
                    'vehicle_id' => $vehicle->id, 'amount' => $record->total_cost, 'currency' => $record->currency,
                    'expense_date' => $performedOn->toDateString(),
                    'description' => "Maintenance {$locked->reference}: ".str($locked->description)->limit(200),
                    'vendor' => $record->workshop?->name ?? $record->mechanic, 'invoice_number' => $record->invoice_number,
                ]);
                $expense->maintenance_record_id = $record->id;
                $this->expenses->book($expense, $by, ExpenseStatus::Pending, $by, 'Booked on completion of '.$locked->reference);
            }

            // Restart the preventive interval for this type of work.
            MaintenanceSchedule::query()
                ->where('vehicle_id', $vehicle->id)->where('is_active', true)
                ->where(fn ($q) => $q->where('maintenance_type', $locked->maintenance_type->value)->when($locked->maintenance_schedule_id, fn ($q, $id) => $q->orWhere('id', $id)))
                ->get()->each(fn (MaintenanceSchedule $s) => $this->schedules->markPerformed($s, $odometer, $performedOn));

            // The defects that caused this work are fixed.
            $note = "Fixed by maintenance {$locked->reference}";
            InspectionIssue::query()->where('maintenance_request_id', $locked->id)->where('status', 'OPEN')->get()
                ->each(function (InspectionIssue $issue) use ($by, $note) {
                    $issue->forceFill(['status' => 'RESOLVED', 'resolved_by' => $by->id, 'resolved_at' => now(), 'resolution_notes' => $note])->save();
                    $this->audit->log('inspection.issue_resolved', $issue, new: ['notes' => $note], actor: $by);
                });
            Incident::query()->where('maintenance_request_id', $locked->id)->where('status', '!=', IncidentStatus::Resolved->value)->get()
                ->each(function (Incident $incident) use ($by, $note) {
                    $incident->forceFill(['status' => IncidentStatus::Resolved, 'handled_by' => $by->id, 'acknowledged_at' => $incident->acknowledged_at ?? now(), 'resolved_at' => now(), 'resolution_notes' => $note])->save();
                    $this->audit->log('incident.resolved', $incident, new: ['notes' => $note], actor: $by);
                });

            $this->audit->log('maintenance.completed', $locked, new: [
                'record_id' => $record->id, 'total_cost' => $record->total_cost, 'odometer' => $odometer,
            ], actor: $by);

            $this->release($vehicle->fresh());

            return $record;
        });

        $vehicle = $record->vehicle;
        $this->notify->send(
            NotificationEvent::MaintenanceCompleted, $record->company_id,
            "Maintenance completed on {$vehicle?->registration_number}",
            "{$request->reference} completed. Vehicle status: ".($vehicle?->fresh()?->status->value ?? 'unknown').'.',
            "/maintenance/requests/{$request->id}", permissions: [Permission::VehiclesManage->value, Permission::TripsAssign->value], exclude: $by,
        );

        return $record;
    }

    /** Back on the road unless other work is in progress; defects keep it out of service. */
    private function release(Vehicle $vehicle): void
    {
        if ($vehicle->status !== VehicleStatus::Maintenance) {
            return;
        }
        $otherWork = MaintenanceRequest::query()->where('vehicle_id', $vehicle->id)->where('status', MaintenanceStatus::InProgress->value)->exists();
        if ($otherWork) {
            return;
        }
        $this->vehicles->setOperationalStatus($vehicle, VehicleStatus::Available, 'Maintenance completed');
        $this->sync->vehicle($vehicle);
    }

    private function transition(MaintenanceRequest $request, MaintenanceStatus $to, User $by, ?string $notes, callable $apply): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $to, $by, $notes, $apply) {
            $locked = $this->lock($request);
            $from = $locked->status;
            if (! $from->canTransitionTo($to)) {
                throw new BusinessRuleException("A request that is {$from->value} cannot become {$to->value}.", 'INVALID_TRANSITION');
            }
            $apply($locked);
            $locked->status = $to;
            $locked->save();
            $this->audit->log('maintenance.'.strtolower($to->value), $locked, old: ['status' => $from->value], new: ['status' => $to->value, 'notes' => $notes], actor: $by);

            return $locked;
        });
    }

    private function lock(MaintenanceRequest $request): MaintenanceRequest
    {
        /** @var MaintenanceRequest */
        return MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
    }
}
