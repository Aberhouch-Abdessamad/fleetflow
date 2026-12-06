<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Enums\ExpenseStatus;
use App\Enums\FuelStatus;
use App\Enums\MaintenanceStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\FuelRecord;
use App\Models\Incident;
use App\Models\MaintenanceRecord;
use App\Models\MaintenanceRequest;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A vehicle's operational history, limited to what the user may see. */
class VehicleActivityController extends Controller
{
    public function __invoke(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorize('view', $vehicle);
        $user = $request->user();
        $can = fn (Permission ...$p) => collect($p)->contains(fn (Permission $x) => $user->hasPermissionTo($x->value));
        $out = [];

        if ($can(Permission::TripsView)) {
            $out['trips'] = Trip::query()->with('driver:id,full_name')->where('vehicle_id', $vehicle->id)->latest('planned_departure_at')->limit(10)->get()
                ->map(fn (Trip $t) => [
                    'id' => $t->id, 'reference' => $t->reference, 'status' => $t->status->value, 'driver' => $t->driver?->full_name,
                    'destination' => $t->destination_address, 'planned_departure_at' => $t->planned_departure_at?->toIso8601String(), 'distance_km' => $t->distanceDriven(),
                ]);
        }
        if ($can(Permission::FuelView, Permission::FuelReview)) {
            $out['fuel'] = FuelRecord::query()->where('vehicle_id', $vehicle->id)->latest('filled_at')->limit(10)->get()
                ->map(fn (FuelRecord $f) => [
                    'id' => $f->id, 'reference' => $f->reference, 'status' => $f->status->value, 'quantity_l' => (float) $f->quantity_l,
                    'total_cost' => (float) $f->total_cost, 'currency' => $f->currency, 'odometer' => $f->odometer, 'filled_at' => $f->filled_at->toIso8601String(),
                    'consumption_l_100km' => $f->consumption_l_100km !== null ? (float) $f->consumption_l_100km : null, 'flags' => count($f->anomalies ?? []),
                ]);
            $out['fuel_avg_l_100km'] = ($avg = FuelRecord::query()->where('vehicle_id', $vehicle->id)->where('status', FuelStatus::Approved->value)->whereNotNull('consumption_l_100km')->avg('consumption_l_100km')) !== null ? round((float) $avg, 2) : null;
        }
        if ($can(Permission::MaintenanceView)) {
            $out['maintenance_open'] = MaintenanceRequest::query()->where('vehicle_id', $vehicle->id)->whereIn('status', MaintenanceStatus::openValues())->latest()->get()
                ->map(fn (MaintenanceRequest $r) => ['id' => $r->id, 'reference' => $r->reference, 'status' => $r->status->value, 'priority' => $r->priority->value, 'maintenance_type' => $r->maintenance_type->value, 'description' => $r->description]);
            $out['maintenance_history'] = MaintenanceRecord::query()->where('vehicle_id', $vehicle->id)->latest('performed_on')->limit(10)->get()
                ->map(fn (MaintenanceRecord $r) => [
                    'id' => $r->id, 'request_id' => $r->maintenance_request_id, 'maintenance_type' => $r->maintenance_type->value, 'performed_on' => $r->performed_on->toDateString(),
                    'odometer' => $r->odometer, 'total_cost' => (float) $r->total_cost, 'currency' => $r->currency,
                ]);
        }
        if ($can(Permission::TripsView, Permission::VehiclesView)) {
            $out['incidents'] = Incident::query()->where('vehicle_id', $vehicle->id)->latest('occurred_at')->limit(10)->get()
                ->map(fn (Incident $i) => ['id' => $i->id, 'reference' => $i->reference, 'type' => $i->type->value, 'severity' => $i->severity->value, 'status' => $i->status->value, 'occurred_at' => $i->occurred_at->toIso8601String()]);
        }
        if ($can(Permission::ExpensesView, Permission::ExpensesApprove, Permission::ReportsFinancial)) {
            $since = today()->subMonthsNoOverflow(12)->toDateString();
            $base = Expense::query()->where('vehicle_id', $vehicle->id)->whereIn('status', ExpenseStatus::countedValues())->where('expense_date', '>=', $since);
            $out['costs_12m'] = [
                'fuel' => round((float) (clone $base)->whereNotNull('fuel_record_id')->sum('amount'), 2),
                'maintenance' => round((float) (clone $base)->whereNotNull('maintenance_record_id')->sum('amount'), 2),
                'other' => round((float) (clone $base)->whereNull('fuel_record_id')->whereNull('maintenance_record_id')->sum('amount'), 2),
            ];
        }

        return response()->json(['data' => $out]);
    }
}
