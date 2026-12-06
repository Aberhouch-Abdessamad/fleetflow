<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ExpenseStatus;
use App\Enums\FuelStatus;
use App\Enums\TripStatus;
use App\Models\CompanySetting;
use App\Models\Delivery;
use App\Models\Driver;
use App\Models\Expense;
use App\Models\FuelRecord;
use App\Models\Incident;
use App\Models\MaintenanceRecord;
use App\Models\Trip;
use App\Models\TripAssignment;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds tabular reports from tenant data. Every report returns the same
 * shape so the UI and exports can render any of them:
 *   { title, columns: [{key, label, type}], rows: [...], summary: [{label, value, type}] }
 * Column types: text, number, money, percent, date, datetime.
 */
final class ReportService
{
    public const TYPES = ['fleet', 'drivers', 'trips', 'financial'];

    /**
     * @param  array{from: Carbon, to: Carbon, branch_id?: ?int, vehicle_id?: ?int, driver_id?: ?int}  $f
     * @return array<string, mixed>
     */
    public function build(string $type, array $f): array
    {
        $currency = CompanySetting::query()->value('currency') ?? config('fleetflow.company_defaults.currency');
        $report = match ($type) {
            'fleet' => $this->fleet($f),
            'drivers' => $this->drivers($f),
            'trips' => $this->trips($f),
            'financial' => $this->financial($f),
        };

        return [
            'type' => $type,
            'from' => $f['from']->toDateString(),
            'to' => $f['to']->toDateString(),
            'currency' => $currency,
            'generated_at' => now()->toIso8601String(),
            ...$report,
        ];
    }

    /** @param array<string, mixed> $f */
    private function fleet(array $f): array
    {
        [$from, $to] = [$f['from']->copy()->startOfDay(), $f['to']->copy()->endOfDay()];

        $vehicles = Vehicle::query()->with('category:id,name')
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['vehicle_id'] ?? null, fn ($q, $v) => $q->whereKey($v))
            ->orderBy('registration_number')->get();
        $ids = $vehicles->pluck('id');

        $trips = Trip::query()->whereIn('vehicle_id', $ids)->where('status', TripStatus::Completed->value)->whereBetween('completed_at', [$from, $to])
            ->get(['vehicle_id', 'departure_mileage', 'arrival_mileage', 'actual_departure_at'])->groupBy('vehicle_id');
        $fuel = $this->sumBy(FuelRecord::query()->whereIn('vehicle_id', $ids)->where('status', FuelStatus::Approved->value)->whereBetween('filled_at', [$from, $to]), 'vehicle_id', ['quantity_l', 'total_cost']);
        $maintenance = $this->sumBy(MaintenanceRecord::query()->whereIn('vehicle_id', $ids)
            ->whereDate('performed_on', '>=', $from->toDateString())
            ->whereDate('performed_on', '<=', $to->toDateString()), 'vehicle_id', ['total_cost']);
        $other = $this->sumBy(Expense::query()->whereIn('vehicle_id', $ids)->whereIn('status', ExpenseStatus::countedValues())
            ->whereNull('fuel_record_id')->whereNull('maintenance_record_id')
            ->whereDate('expense_date', '>=', $from->toDateString())
            ->whereDate('expense_date', '<=', $to->toDateString()), 'vehicle_id', ['amount']);
        $incidents = Incident::query()->whereIn('vehicle_id', $ids)->whereBetween('occurred_at', [$from, $to])->selectRaw('vehicle_id, COUNT(*) as c')->groupBy('vehicle_id')->pluck('c', 'vehicle_id');

        $rows = $vehicles->map(function (Vehicle $v) use ($trips, $fuel, $maintenance, $other, $incidents) {
            $t = $trips->get($v->id, collect());
            $distance = (int) $t->sum(fn ($x) => $x->arrival_mileage !== null && $x->departure_mileage !== null ? $x->arrival_mileage - $x->departure_mileage : 0);
            $litres = (float) ($fuel[$v->id]->quantity_l ?? 0);
            $fuelCost = (float) ($fuel[$v->id]->total_cost ?? 0);
            $maint = (float) ($maintenance[$v->id]->total_cost ?? 0);
            $otherCost = (float) ($other[$v->id]->amount ?? 0);
            $total = $fuelCost + $maint + $otherCost;

            return [
                'vehicle' => $v->registration_number,
                'name' => $v->name,
                'category' => $v->category?->name,
                'status' => $v->status->value,
                'trips' => $t->count(),
                'active_days' => $t->map(fn ($x) => $x->actual_departure_at?->toDateString())->filter()->unique()->count(),
                'distance_km' => $distance,
                'fuel_l' => round($litres, 2),
                'l_per_100km' => $distance > 0 && $litres > 0 ? round($litres / $distance * 100, 2) : null,
                'fuel_cost' => round($fuelCost, 2),
                'maintenance_cost' => round($maint, 2),
                'other_cost' => round($otherCost, 2),
                'total_cost' => round($total, 2),
                'cost_per_km' => $distance > 0 ? round($total / $distance, 3) : null,
                'incidents' => (int) ($incidents[$v->id] ?? 0),
            ];
        })->values();

        return [
            'title' => 'Fleet utilisation & cost',
            'columns' => [
                ['key' => 'vehicle', 'label' => 'Vehicle', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
                ['key' => 'category', 'label' => 'Category', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
                ['key' => 'trips', 'label' => 'Trips', 'type' => 'number'],
                ['key' => 'active_days', 'label' => 'Active days', 'type' => 'number'],
                ['key' => 'distance_km', 'label' => 'Distance (km)', 'type' => 'number'],
                ['key' => 'fuel_l', 'label' => 'Fuel (L)', 'type' => 'number'],
                ['key' => 'l_per_100km', 'label' => 'L/100 km', 'type' => 'number'],
                ['key' => 'fuel_cost', 'label' => 'Fuel cost', 'type' => 'money'],
                ['key' => 'maintenance_cost', 'label' => 'Maintenance', 'type' => 'money'],
                ['key' => 'other_cost', 'label' => 'Other expenses', 'type' => 'money'],
                ['key' => 'total_cost', 'label' => 'Total cost', 'type' => 'money'],
                ['key' => 'cost_per_km', 'label' => 'Cost / km', 'type' => 'money'],
                ['key' => 'incidents', 'label' => 'Incidents', 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Vehicles', 'value' => $rows->count(), 'type' => 'number'],
                ['label' => 'Trips completed', 'value' => $rows->sum('trips'), 'type' => 'number'],
                ['label' => 'Distance (km)', 'value' => $rows->sum('distance_km'), 'type' => 'number'],
                ['label' => 'Total cost', 'value' => round($rows->sum('total_cost'), 2), 'type' => 'money'],
                ['label' => 'Cost / km', 'value' => $rows->sum('distance_km') > 0 ? round($rows->sum('total_cost') / $rows->sum('distance_km'), 3) : null, 'type' => 'money'],
            ],
        ];
    }

    /** @param array<string, mixed> $f */
    private function drivers(array $f): array
    {
        [$from, $to] = [$f['from']->copy()->startOfDay(), $f['to']->copy()->endOfDay()];
        $drivers = Driver::query()
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['driver_id'] ?? null, fn ($q, $d) => $q->whereKey($d))
            ->orderBy('full_name')->get();
        $ids = $drivers->pluck('id');

        $trips = Trip::query()->whereIn('driver_id', $ids)
            ->whereIn('status', [TripStatus::Completed->value, TripStatus::Failed->value])
            ->where(fn ($q) => $q->whereBetween('completed_at', [$from, $to])->orWhere(fn ($q) => $q->whereNull('completed_at')->whereBetween('updated_at', [$from, $to])))
            ->get(['id', 'driver_id', 'status', 'expected_arrival_at', 'actual_arrival_at', 'departure_mileage', 'arrival_mileage'])->groupBy('driver_id');
        $tripIds = $trips->flatten(1)->pluck('id');
        $deliveries = Delivery::query()->whereIn('trip_id', $tripIds)->get(['trip_id', 'status']);
        $deliveryByDriver = $deliveries->groupBy(fn ($d) => $trips->flatten(1)->firstWhere('id', $d->trip_id)?->driver_id);
        $incidents = Incident::query()->whereIn('driver_id', $ids)->whereBetween('occurred_at', [$from, $to])->selectRaw('driver_id, COUNT(*) as c')->groupBy('driver_id')->pluck('c', 'driver_id');
        $rejections = TripAssignment::query()->whereIn('driver_id', $ids)->where('status', 'REJECTED')->whereBetween('responded_at', [$from, $to])
            ->selectRaw('driver_id, COUNT(*) as c')->groupBy('driver_id')->pluck('c', 'driver_id');
        $fuel = $this->sumBy(FuelRecord::query()->whereIn('driver_id', $ids)->where('status', FuelStatus::Approved->value)->whereBetween('filled_at', [$from, $to]), 'driver_id', ['quantity_l']);

        $rows = $drivers->map(function (Driver $d) use ($trips, $deliveryByDriver, $incidents, $rejections, $fuel) {
            $t = $trips->get($d->id, collect());
            $completed = $t->filter(fn ($x) => $x->status === TripStatus::Completed);
            $timed = $completed->filter(fn ($x) => $x->expected_arrival_at && $x->actual_arrival_at);
            $onTime = $timed->filter(fn ($x) => $x->actual_arrival_at->lte($x->expected_arrival_at))->count();
            $del = $deliveryByDriver->get($d->id, collect());
            $delivered = $del->filter(fn ($x) => self::sv($x->status) === 'DELIVERED')->count();
            $failedDel = $del->filter(fn ($x) => self::sv($x->status) === 'FAILED')->count();

            return [
                'driver' => $d->full_name,
                'employee_number' => $d->employee_number,
                'status' => $d->status->value,
                'trips_completed' => $completed->count(),
                'trips_failed' => $t->count() - $completed->count(),
                'on_time_pct' => $timed->count() > 0 ? round($onTime / $timed->count() * 100, 1) : null,
                'distance_km' => (int) $completed->sum(fn ($x) => $x->arrival_mileage !== null && $x->departure_mileage !== null ? $x->arrival_mileage - $x->departure_mileage : 0),
                'deliveries' => $delivered,
                'failed_deliveries' => $failedDel,
                'delivery_success_pct' => ($delivered + $failedDel) > 0 ? round($delivered / ($delivered + $failedDel) * 100, 1) : null,
                'rejected_assignments' => (int) ($rejections[$d->id] ?? 0),
                'incidents' => (int) ($incidents[$d->id] ?? 0),
                'fuel_l' => round((float) ($fuel[$d->id]->quantity_l ?? 0), 2),
            ];
        })->values();

        $allTimed = $rows->filter(fn ($r) => $r['on_time_pct'] !== null);

        return [
            'title' => 'Driver performance',
            'columns' => [
                ['key' => 'driver', 'label' => 'Driver', 'type' => 'text'],
                ['key' => 'employee_number', 'label' => 'Employee no.', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
                ['key' => 'trips_completed', 'label' => 'Trips completed', 'type' => 'number'],
                ['key' => 'trips_failed', 'label' => 'Trips failed', 'type' => 'number'],
                ['key' => 'on_time_pct', 'label' => 'On time', 'type' => 'percent'],
                ['key' => 'distance_km', 'label' => 'Distance (km)', 'type' => 'number'],
                ['key' => 'deliveries', 'label' => 'Delivered', 'type' => 'number'],
                ['key' => 'failed_deliveries', 'label' => 'Failed deliveries', 'type' => 'number'],
                ['key' => 'delivery_success_pct', 'label' => 'Delivery success', 'type' => 'percent'],
                ['key' => 'rejected_assignments', 'label' => 'Rejected assignments', 'type' => 'number'],
                ['key' => 'incidents', 'label' => 'Incidents', 'type' => 'number'],
                ['key' => 'fuel_l', 'label' => 'Fuel recorded (L)', 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Drivers', 'value' => $rows->count(), 'type' => 'number'],
                ['label' => 'Trips completed', 'value' => $rows->sum('trips_completed'), 'type' => 'number'],
                ['label' => 'Deliveries', 'value' => $rows->sum('deliveries'), 'type' => 'number'],
                ['label' => 'Average on-time', 'value' => $allTimed->isNotEmpty() ? round($allTimed->avg('on_time_pct'), 1) : null, 'type' => 'percent'],
            ],
        ];
    }

    /** @param array<string, mixed> $f */
    private function trips(array $f): array
    {
        [$from, $to] = [$f['from']->copy()->startOfDay(), $f['to']->copy()->endOfDay()];
        $trips = Trip::query()->with(['vehicle:id,registration_number', 'driver:id,full_name'])->withCount('orders')
            ->whereBetween('planned_departure_at', [$from, $to])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['vehicle_id'] ?? null, fn ($q, $v) => $q->where('vehicle_id', $v))
            ->when($f['driver_id'] ?? null, fn ($q, $d) => $q->where('driver_id', $d))
            ->orderBy('planned_departure_at')->limit(5000)->get();
        $deliveries = Delivery::query()->whereIn('trip_id', $trips->pluck('id'))->get(['trip_id', 'status'])->groupBy('trip_id');

        $rows = $trips->map(function (Trip $t) use ($deliveries) {
            $d = $deliveries->get($t->id, collect());
            $onTime = $t->actual_arrival_at && $t->expected_arrival_at ? $t->actual_arrival_at->lte($t->expected_arrival_at) : null;

            return [
                'reference' => $t->reference,
                'status' => $t->status->value,
                'vehicle' => $t->vehicle?->registration_number,
                'driver' => $t->driver?->full_name,
                'origin' => $t->origin_address,
                'destination' => $t->destination_address,
                'planned_departure' => $t->planned_departure_at?->toIso8601String(),
                'actual_departure' => $t->actual_departure_at?->toIso8601String(),
                'actual_arrival' => $t->actual_arrival_at?->toIso8601String(),
                'on_time' => $onTime === null ? null : ($onTime ? 'Yes' : 'No'),
                'distance_km' => $t->distanceDriven(),
                'orders' => $t->orders_count,
                'delivered' => $d->filter(fn ($x) => self::sv($x->status) === 'DELIVERED')->count(),
                'failed' => $d->filter(fn ($x) => self::sv($x->status) === 'FAILED')->count(),
            ];
        })->values();

        $byStatus = $rows->countBy('status');

        return [
            'title' => 'Trips',
            'columns' => [
                ['key' => 'reference', 'label' => 'Trip', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
                ['key' => 'vehicle', 'label' => 'Vehicle', 'type' => 'text'],
                ['key' => 'driver', 'label' => 'Driver', 'type' => 'text'],
                ['key' => 'origin', 'label' => 'Origin', 'type' => 'text'],
                ['key' => 'destination', 'label' => 'Destination', 'type' => 'text'],
                ['key' => 'planned_departure', 'label' => 'Planned departure', 'type' => 'datetime'],
                ['key' => 'actual_departure', 'label' => 'Departed', 'type' => 'datetime'],
                ['key' => 'actual_arrival', 'label' => 'Arrived', 'type' => 'datetime'],
                ['key' => 'on_time', 'label' => 'On time', 'type' => 'text'],
                ['key' => 'distance_km', 'label' => 'Distance (km)', 'type' => 'number'],
                ['key' => 'orders', 'label' => 'Orders', 'type' => 'number'],
                ['key' => 'delivered', 'label' => 'Delivered', 'type' => 'number'],
                ['key' => 'failed', 'label' => 'Failed', 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Trips', 'value' => $rows->count(), 'type' => 'number'],
                ['label' => 'Completed', 'value' => (int) ($byStatus['COMPLETED'] ?? 0), 'type' => 'number'],
                ['label' => 'Failed / cancelled', 'value' => (int) ($byStatus['FAILED'] ?? 0) + (int) ($byStatus['CANCELLED'] ?? 0), 'type' => 'number'],
                ['label' => 'On-time rate', 'value' => ($n = $rows->whereNotNull('on_time')->count()) > 0 ? round($rows->where('on_time', 'Yes')->count() / $n * 100, 1) : null, 'type' => 'percent'],
                ['label' => 'Distance (km)', 'value' => (int) $rows->sum('distance_km'), 'type' => 'number'],
            ],
        ];
    }

    /** @param array<string, mixed> $f */
    private function financial(array $f): array
    {
        $expenses = Expense::query()->with(['category:id,name', 'vehicle:id,registration_number', 'submitter:id,name'])
            ->whereIn('status', ExpenseStatus::countedValues())
            ->whereDate('expense_date', '>=', $f['from']->toDateString())
            ->whereDate('expense_date', '<=', $f['to']->toDateString())
            ->when($f['vehicle_id'] ?? null, fn ($q, $v) => $q->where('vehicle_id', $v))
            ->when($f['driver_id'] ?? null, fn ($q, $d) => $q->where('driver_id', $d))
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->whereHas('vehicle', fn ($v) => $v->where('branch_id', $b)))
            ->orderBy('expense_date')->limit(10000)->get();

        $rows = $expenses->map(fn (Expense $e) => [
            'reference' => $e->reference,
            'date' => $e->expense_date->toDateString(),
            'category' => $e->category?->name,
            'description' => $e->description,
            'vehicle' => $e->vehicle?->registration_number,
            'vendor' => $e->vendor,
            'status' => $e->status->value,
            'amount' => (float) $e->amount,
            'submitted_by' => $e->submitter?->name,
        ])->values();

        /** @var Collection<string, float> $byCategory */
        $byCategory = $rows->groupBy('category')->map(fn ($g) => round((float) $g->sum('amount'), 2))->sortDesc();
        $byMonth = $rows->groupBy(fn ($r) => substr($r['date'], 0, 7))->map(fn ($g) => round((float) $g->sum('amount'), 2))->sortKeys();

        return [
            'title' => 'Financial — approved & paid expenses',
            'columns' => [
                ['key' => 'reference', 'label' => 'Expense', 'type' => 'text'],
                ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                ['key' => 'category', 'label' => 'Category', 'type' => 'text'],
                ['key' => 'description', 'label' => 'Description', 'type' => 'text'],
                ['key' => 'vehicle', 'label' => 'Vehicle', 'type' => 'text'],
                ['key' => 'vendor', 'label' => 'Vendor', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Amount', 'type' => 'money'],
                ['key' => 'submitted_by', 'label' => 'Submitted by', 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Total spend', 'value' => round((float) $rows->sum('amount'), 2), 'type' => 'money'],
                ['label' => 'Paid', 'value' => round((float) $rows->where('status', 'PAID')->sum('amount'), 2), 'type' => 'money'],
                ['label' => 'Approved, unpaid', 'value' => round((float) $rows->where('status', 'APPROVED')->sum('amount'), 2), 'type' => 'money'],
                ['label' => 'Expenses', 'value' => $rows->count(), 'type' => 'number'],
            ],
            'breakdowns' => [
                'by_category' => $byCategory->map(fn ($v, $k) => ['label' => $k ?: 'Uncategorised', 'value' => $v])->values(),
                'by_month' => $byMonth->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values(),
            ],
        ];
    }

    private static function sv(mixed $status): ?string
    {
        return $status instanceof \BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  list<string>  $columns
     * @return Collection<int|string, object>
     */
    private function sumBy($query, string $key, array $columns): Collection
    {
        $select = collect($columns)->map(fn ($c) => "COALESCE(SUM({$c}),0) as {$c}")->implode(', ');

        return $query->selectRaw("{$key}, {$select}")->groupBy($key)->get()->keyBy($key);
    }
}
