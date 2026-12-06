<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\ExpenseStatus;
use App\Enums\FuelStatus;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Enums\TripStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySequence;
use App\Models\CompanySetting;
use App\Models\Driver;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FuelRecord;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\MileageService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class FuelService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttachmentService $files,
        private readonly MileageService $mileage,
        private readonly FuelAnomalyDetector $detector,
        private readonly NotificationDispatcher $notify,
        private readonly ExpenseService $expenses,
    ) {
    }

    /**
     * Driver portal submission: the vehicle must be the one on the driver's
     * running trip, or on a trip they finished in the last 24 hours.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $receipts
     */
    public function submitAsDriver(array $data, Driver $driver, User $by, array $receipts): FuelRecord
    {
        if (config('fleetflow.fuel_anomaly.driver_receipt_required') && $receipts === []) {
            throw new BusinessRuleException('A photo of the receipt is required.', 'RECEIPT_REQUIRED', ['receipts' => ['Attach the receipt.']]);
        }

        $trip = Trip::query()
            ->where('driver_id', $driver->id)
            ->where(fn ($q) => $q->whereIn('status', [TripStatus::InProgress->value, TripStatus::Delayed->value])
                ->orWhere(fn ($q) => $q->where('status', TripStatus::Completed->value)->where('actual_arrival_at', '>=', now()->subDay())))
            ->when(isset($data['trip_id']), fn ($q) => $q->whereKey($data['trip_id']))
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', [TripStatus::InProgress->value, TripStatus::Delayed->value])
            ->latest('actual_departure_at')
            ->first();

        if ($trip === null || $trip->vehicle_id === null) {
            throw new BusinessRuleException('Fuel can be recorded during a trip or within 24 hours after finishing it.', 'NO_ELIGIBLE_TRIP');
        }

        return $this->submit($data, $trip->vehicle, $by, $trip, $driver, $receipts);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $receipts
     */
    public function submit(array $data, Vehicle $vehicle, User $by, ?Trip $trip = null, ?Driver $driver = null, array $receipts = []): FuelRecord
    {
        $filledAt = isset($data['filled_at']) ? Carbon::parse($data['filled_at']) : now();
        if ($filledAt->isFuture()) {
            throw new BusinessRuleException('The fill time cannot be in the future.', 'VALIDATION_FAILED', ['filled_at' => ['Cannot be in the future.']]);
        }

        $record = DB::transaction(function () use ($data, $vehicle, $by, $trip, $driver, $receipts, $filledAt) {
            /** @var Vehicle $locked */
            $locked = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $this->mileage->assertValid($locked, (int) $data['odometer']);

            $quantity = round((float) $data['quantity_l'], 2);
            $unitPrice = round((float) $data['unit_price'], 3);

            $record = new FuelRecord([
                'vehicle_id' => $locked->id,
                'driver_id' => $driver?->id ?? $trip?->driver_id,
                'trip_id' => $trip?->id,
                'fuel_type' => $data['fuel_type'] ?? $locked->fuel_type,
                'quantity_l' => $quantity,
                'unit_price' => $unitPrice,
                'total_cost' => round($quantity * $unitPrice, 2),
                'currency' => CompanySetting::query()->value('currency') ?? config('fleetflow.company_defaults.currency'),
                'odometer' => (int) $data['odometer'],
                'full_tank' => (bool) ($data['full_tank'] ?? true),
                'station' => $data['station'] ?? null,
                'payment_method' => $data['payment_method'],
                'filled_at' => $filledAt,
                'notes' => $data['notes'] ?? null,
            ]);
            $record->reference = CompanySequence::nextReference('fuel', 'FUEL', $by->company_id);
            $record->submitted_by = $by->id;
            $record->status = FuelStatus::Pending;
            $record->consumption_l_100km = $this->detector->consumption($record);
            $record->anomalies = $this->detector->detect($record, $locked) ?: null;
            $record->save();

            $this->mileage->record($locked, $record->odometer, 'FUEL', $by, $record, $filledAt);

            foreach ($receipts as $file) {
                $this->files->store($record, $file, 'receipt', $by);
            }

            $this->audit->log('fuel.submitted', $record, new: [
                'reference' => $record->reference, 'quantity_l' => $quantity, 'total_cost' => $record->total_cost, 'anomalies' => $record->anomalies,
            ], actor: $by);

            return $record;
        });

        $flags = $record->anomalies ? ' Flags: '.implode(', ', $record->anomalies).'.' : '';
        $this->notify->send(
            NotificationEvent::FuelSubmitted, $record->company_id,
            "Fuel record {$record->reference} awaits review",
            "{$vehicle->registration_number}: {$record->quantity_l} L for {$record->total_cost} {$record->currency}.{$flags}",
            "/app/fuel/{$record->id}", permissions: [Permission::FuelReview->value], severity: $record->anomalies ? 'warning' : 'info', exclude: $by,
        );

        return $record;
    }

    /**
     * Approve or reject a pending record. Approval books a FUEL expense that
     * enters the payment workflow already approved.
     */
    public function review(FuelRecord $record, User $by, bool $approve, ?string $notes = null): FuelRecord
    {
        $record = DB::transaction(function () use ($record, $by, $approve, $notes) {
            /** @var FuelRecord $locked */
            $locked = FuelRecord::query()->lockForUpdate()->findOrFail($record->id);

            if ($locked->status !== FuelStatus::Pending) {
                throw new BusinessRuleException('This fuel record has already been reviewed.', 'ALREADY_REVIEWED');
            }
            if ($locked->submitted_by === $by->id) {
                throw new BusinessRuleException('You cannot review a fuel record you submitted.', 'SELF_APPROVAL');
            }
            if (! $approve && blank($notes)) {
                throw new BusinessRuleException('Give a reason for rejecting.', 'VALIDATION_FAILED', ['reason' => ['Required.']]);
            }

            $locked->status = $approve ? FuelStatus::Approved : FuelStatus::Rejected;
            $locked->reviewed_by = $by->id;
            $locked->reviewed_at = now();
            $locked->review_notes = $notes;
            $locked->save();

            if ($approve) {
                $expense = new Expense([
                    'expense_category_id' => ExpenseCategory::forCode(ExpenseCategory::FUEL)->id,
                    'vehicle_id' => $locked->vehicle_id, 'driver_id' => $locked->driver_id, 'trip_id' => $locked->trip_id,
                    'amount' => $locked->total_cost, 'currency' => $locked->currency,
                    'expense_date' => $locked->filled_at->toDateString(),
                    'description' => "Fuel {$locked->reference}: {$locked->quantity_l} L".($locked->station ? " at {$locked->station}" : ''),
                    'vendor' => $locked->station, 'payment_method' => $locked->payment_method->value,
                ]);
                $expense->fuel_record_id = $locked->id;
                $this->expenses->book($expense, $locked->submitter ?? $by, ExpenseStatus::Approved, $by, 'Approved via fuel record '.$locked->reference);
            }

            $this->audit->log($approve ? 'fuel.approved' : 'fuel.rejected', $locked, new: ['status' => $locked->status->value, 'notes' => $notes], actor: $by);

            return $locked;
        });

        if ($record->submitted_by && $record->submitted_by !== $by->id) {
            $this->notify->send(
                $approve ? NotificationEvent::ExpenseApproved : NotificationEvent::ExpenseRejected, $record->company_id,
                $approve ? "Fuel record {$record->reference} approved" : "Fuel record {$record->reference} rejected",
                $approve ? 'Your fuel submission was approved.' : "Reason: {$notes}",
                null, users: User::query()->whereKey($record->submitted_by)->get(), severity: $approve ? 'success' : 'warning',
            );
        }

        return $record;
    }

    /**
     * Fuel figures for a period, by vehicle, from approved records only.
     *
     * @return array<string, mixed>
     */
    public function analytics(Carbon $from, Carbon $to, ?int $vehicleId = null): array
    {
        $base = FuelRecord::query()
            ->where('status', FuelStatus::Approved->value)
            ->whereBetween('filled_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId));

        $totals = (clone $base)->selectRaw('COUNT(*) as fills, COALESCE(SUM(quantity_l),0) as litres, COALESCE(SUM(total_cost),0) as cost')->first();

        $byVehicle = (clone $base)
            ->selectRaw('vehicle_id, COUNT(*) as fills, SUM(quantity_l) as litres, SUM(total_cost) as cost, AVG(consumption_l_100km) as avg_consumption, MIN(odometer) as min_odo, MAX(odometer) as max_odo')
            ->groupBy('vehicle_id')->get();
        $vehicles = Vehicle::withTrashed()->whereIn('id', $byVehicle->pluck('vehicle_id'))->get(['id', 'registration_number', 'name'])->keyBy('id');

        $perMonth = (clone $base)->get(['filled_at', 'quantity_l', 'total_cost'])
            ->groupBy(fn (FuelRecord $r) => $r->filled_at->format('Y-m'))
            ->map(fn ($rows, $month) => ['month' => $month, 'litres' => round((float) $rows->sum('quantity_l'), 2), 'cost' => round((float) $rows->sum('total_cost'), 2)])
            ->sortKeys()->values();

        $pending = FuelRecord::query()->where('status', FuelStatus::Pending->value)->count();
        $flagged = (clone $base)->whereNotNull('anomalies')->count();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currency' => CompanySetting::query()->value('currency') ?? config('fleetflow.company_defaults.currency'),
            'totals' => [
                'fills' => (int) $totals->fills,
                'litres' => round((float) $totals->litres, 2),
                'cost' => round((float) $totals->cost, 2),
                'avg_unit_price' => (float) $totals->litres > 0 ? round((float) $totals->cost / (float) $totals->litres, 3) : null,
                'pending_review' => $pending,
                'flagged' => $flagged,
            ],
            'by_vehicle' => $byVehicle->map(fn ($row) => [
                'vehicle' => $vehicles->get($row->vehicle_id)?->only(['id', 'registration_number', 'name']),
                'fills' => (int) $row->fills,
                'litres' => round((float) $row->litres, 2),
                'cost' => round((float) $row->cost, 2),
                'avg_consumption_l_100km' => $row->avg_consumption !== null ? round((float) $row->avg_consumption, 2) : null,
                'cost_per_km' => ($row->max_odo - $row->min_odo) > 0 ? round((float) $row->cost / ($row->max_odo - $row->min_odo), 3) : null,
            ])->sortByDesc('cost')->values(),
            'per_month' => $perMonth,
        ];
    }
}
