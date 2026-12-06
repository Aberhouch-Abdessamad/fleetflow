<?php

declare(strict_types=1);

namespace Tests\Feature\Maintenance;

use App\Enums\Role;
use App\Enums\TripStatus;
use App\Enums\VehicleStatus;
use App\Models\Expense;
use App\Models\InspectionIssue;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class MaintenanceWorkflowTest extends TestCase
{
    use OperationsSetup;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->setUpOperations();
        $this->manager = $this->userWithRole(Role::MaintenanceManager, $this->company);
        $this->actingAsUser($this->manager);
    }

    private function open(array $overrides = []): int
    {
        return $this->postJson('/api/v1/maintenance/requests', [
            'vehicle_id' => $this->vehicle->id, 'maintenance_type' => 'OIL_CHANGE', 'description' => 'Oil change due', ...$overrides,
        ])->assertCreated()->assertJsonPath('data.status', 'REQUESTED')->json('data.id');
    }

    private function inProgress(): int
    {
        $id = $this->open();
        $this->postJson("/api/v1/maintenance/requests/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->postJson("/api/v1/maintenance/requests/{$id}/start")->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');

        return $id;
    }

    public function test_start_takes_vehicle_off_the_road(): void
    {
        $this->inProgress();
        $this->assertSame(VehicleStatus::Maintenance, $this->vehicle->fresh()->status);
    }

    public function test_cannot_start_while_vehicle_has_trips(): void
    {
        $this->newTrip(['status' => TripStatus::Assigned, 'vehicle_id' => $this->vehicle->id, 'driver_id' => $this->driver->id]);
        $id = $this->open();
        $this->postJson("/api/v1/maintenance/requests/{$id}/approve")->assertOk();
        $this->postJson("/api/v1/maintenance/requests/{$id}/start")->assertStatus(422)->assertJsonPath('code', 'VEHICLE_HAS_TRIPS');
        $this->assertSame(VehicleStatus::Available, $this->vehicle->fresh()->status);
    }

    public function test_complete_records_costs_mileage_expense_and_releases_vehicle(): void
    {
        $id = $this->inProgress();

        $this->post("/api/v1/maintenance/requests/{$id}/complete", [
            'odometer' => 10250, 'labor_cost' => 80, 'invoice_number' => 'INV-77',
            'parts' => [['name' => 'Oil filter', 'quantity' => 1, 'unit_cost' => 15], ['name' => 'Engine oil 5L', 'quantity' => 2, 'unit_cost' => 30]],
            'invoices' => [UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.record.parts_cost', 75.0)
            ->assertJsonPath('data.record.total_cost', 155.0)
            ->assertJsonCount(1, 'data.record.invoices');

        $vehicle = $this->vehicle->fresh();
        $this->assertSame(VehicleStatus::Available, $vehicle->status);
        $this->assertSame(10250, $vehicle->current_mileage);

        $expense = Expense::query()->withoutGlobalScopes()->whereNotNull('maintenance_record_id')->firstOrFail();
        $this->assertSame('PENDING', $expense->status->value);
        $this->assertSame('155.00', $expense->amount);
    }

    public function test_complete_rejects_lower_odometer(): void
    {
        $id = $this->inProgress();
        $this->postJson("/api/v1/maintenance/requests/{$id}/complete", ['odometer' => 9000])
            ->assertStatus(422)->assertJsonPath('code', 'MILEAGE_REGRESSION');
        $this->assertSame('IN_PROGRESS', MaintenanceRequest::query()->withoutGlobalScopes()->findOrFail($id)->status->value);
    }

    public function test_completion_resolves_linked_defects_and_restarts_schedule(): void
    {
        $id = $this->inProgress();
        $this->inTenant($this->company, function () use ($id) {
            InspectionIssue::query()->forceCreate([
                'company_id' => $this->company->id, 'inspection_id' => $this->makeInspection(), 'vehicle_id' => $this->vehicle->id,
                'title' => 'Brakes', 'severity' => 'CRITICAL', 'status' => 'OPEN', 'maintenance_request_id' => $id,
            ]);
        });
        $scheduleId = $this->postJson('/api/v1/maintenance/schedules', [
            'vehicle_id' => $this->vehicle->id, 'maintenance_type' => 'OIL_CHANGE', 'interval_km' => 10000, 'last_performed_km' => 0,
        ])->assertCreated()->assertJsonPath('data.next_due_km', 10000)->assertJsonPath('data.state', 'overdue')->json('data.id');

        $this->postJson("/api/v1/maintenance/requests/{$id}/complete", ['odometer' => 10300])->assertOk();

        $this->assertSame('RESOLVED', InspectionIssue::query()->withoutGlobalScopes()->firstOrFail()->status);
        $schedule = MaintenanceSchedule::query()->withoutGlobalScopes()->findOrFail($scheduleId);
        $this->assertSame(20300, $schedule->next_due_km);
        $this->assertSame(VehicleStatus::Available, $this->vehicle->fresh()->status);
    }

    public function test_invalid_transitions(): void
    {
        $id = $this->open();
        $this->postJson("/api/v1/maintenance/requests/{$id}/start")->assertStatus(422)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->postJson("/api/v1/maintenance/requests/{$id}/reject", ['reason' => 'Not needed'])->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->postJson("/api/v1/maintenance/requests/{$id}/approve")->assertStatus(422);
    }

    public function test_schedule_needs_an_interval(): void
    {
        $this->postJson('/api/v1/maintenance/schedules', ['vehicle_id' => $this->vehicle->id, 'maintenance_type' => 'REGULAR_SERVICE'])
            ->assertStatus(422);
    }

    public function test_monitor_opens_request_for_overdue_schedule_once(): void
    {
        $this->postJson('/api/v1/maintenance/schedules', [
            'vehicle_id' => $this->vehicle->id, 'maintenance_type' => 'REGULAR_SERVICE', 'interval_days' => 30, 'last_performed_on' => now()->subDays(40)->toDateString(),
        ])->assertCreated();

        $this->artisan('fleetflow:monitor-maintenance')->assertSuccessful();
        $this->artisan('fleetflow:monitor-maintenance')->assertSuccessful();

        $this->assertSame(1, MaintenanceRequest::query()->withoutGlobalScopes()->where('source', 'SCHEDULE')->count());
    }

    public function test_driver_can_report_only_on_own_vehicle_and_cannot_manage(): void
    {
        $this->newTrip(['status' => TripStatus::InProgress, 'vehicle_id' => $this->vehicle->id, 'driver_id' => $this->driver->id, 'actual_departure_at' => now()]);
        $other = $this->newVehicle();
        $this->actingAsUser($this->driverUser);

        $this->postJson('/api/v1/maintenance/requests', ['vehicle_id' => $other->id, 'maintenance_type' => 'OTHER', 'description' => 'Noise'])->assertForbidden();
        $id = $this->postJson('/api/v1/maintenance/requests', ['vehicle_id' => $this->vehicle->id, 'maintenance_type' => 'OTHER', 'description' => 'Strange noise', 'assigned_mechanic' => 'Me'])
            ->assertCreated()->assertJsonPath('data.source', 'DRIVER')->assertJsonPath('data.assigned_mechanic', null)->json('data.id');
        $this->postJson("/api/v1/maintenance/requests/{$id}/approve")->assertForbidden();
        $this->getJson('/api/v1/maintenance/requests')->assertForbidden();
    }

    public function test_cost_report_and_tenant_isolation(): void
    {
        $id = $this->inProgress();
        $this->postJson("/api/v1/maintenance/requests/{$id}/complete", ['odometer' => 10100, 'labor_cost' => 120])->assertOk();
        $this->getJson('/api/v1/maintenance/records/costs')->assertOk()->assertJsonPath('data.totals.total', 120.0)->assertJsonPath('data.totals.jobs', 1);

        [, $outsider] = $this->tenant(Role::MaintenanceManager);
        $this->actingAsUser($outsider);
        $this->getJson("/api/v1/maintenance/requests/{$id}")->assertNotFound();
        $this->getJson('/api/v1/maintenance/records/costs')->assertOk()->assertJsonPath('data.totals.jobs', 0);
    }

    private function makeInspection(): int
    {
        $inspection = new \App\Models\Inspection();
        $inspection->forceFill([
            'company_id' => $this->company->id, 'reference' => 'INS-TEST-1', 'vehicle_id' => $this->vehicle->id,
            'type' => 'ROUTINE', 'status' => 'FAILED', 'performed_by' => $this->manager->id,
        ])->save();

        return $inspection->id;
    }
}
