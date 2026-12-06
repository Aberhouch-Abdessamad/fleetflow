<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Role;
use App\Enums\TripStatus;
use App\Models\Expense;
use App\Models\FuelRecord;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class FuelTest extends TestCase
{
    use OperationsSetup;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->setUpOperations();
        $this->accountant = $this->userWithRole(Role::Accountant, $this->company);
    }

    private function runningTrip(): Trip
    {
        return $this->newTrip([
            'status' => TripStatus::InProgress, 'driver_id' => $this->driver->id, 'vehicle_id' => $this->vehicle->id,
            'actual_departure_at' => now()->subHour(),
        ]);
    }

    private function driverFill(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        $this->actingAsUser($this->driverUser);

        return $this->post('/api/v1/driver/fuel', [
            'quantity_l' => 60, 'unit_price' => 1.5, 'odometer' => 10400, 'payment_method' => 'FUEL_CARD',
            'full_tank' => true, 'receipts' => [UploadedFile::fake()->image('receipt.jpg')], ...$overrides,
        ], ['Accept' => 'application/json']);
    }

    public function test_driver_records_fuel_on_running_trip_and_mileage_is_updated(): void
    {
        $trip = $this->runningTrip();

        $id = $this->driverFill()->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.total_cost', 90.0)
            ->assertJsonPath('data.trip.id', $trip->id)
            ->json('data.id');

        $this->assertSame(10400, $this->vehicle->fresh()->current_mileage);
        $this->assertCount(1, FuelRecord::query()->withoutGlobalScopes()->findOrFail($id)->receipts()->get());
    }

    public function test_driver_needs_an_eligible_trip_and_a_receipt(): void
    {
        $this->driverFill()->assertStatus(422)->assertJsonPath('code', 'NO_ELIGIBLE_TRIP');

        $this->runningTrip();
        $this->driverFill(['receipts' => []])->assertStatus(422)->assertJsonPath('code', 'RECEIPT_REQUIRED');
    }

    public function test_odometer_cannot_go_backwards(): void
    {
        $this->runningTrip();
        $this->driverFill(['odometer' => 9000])->assertStatus(422)->assertJsonPath('code', 'MILEAGE_REGRESSION');
    }

    public function test_driver_cannot_choose_the_vehicle(): void
    {
        $this->runningTrip();
        $other = $this->newVehicle();
        $this->driverFill(['vehicle_id' => $other->id])->assertStatus(422);
    }

    public function test_approval_books_an_approved_fuel_expense(): void
    {
        $this->runningTrip();
        $id = $this->driverFill()->json('data.id');

        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/fuel-records/{$id}/review", ['decision' => 'approve'])
            ->assertOk()->assertJsonPath('data.status', 'APPROVED');

        $expense = Expense::query()->withoutGlobalScopes()->where('fuel_record_id', $id)->firstOrFail();
        $this->assertSame('APPROVED', $expense->status->value);
        $this->assertSame('90.00', $expense->amount);
        $this->assertSame($this->driverUser->id, $expense->submitted_by);

        // Reviewing twice is refused.
        $this->postJson("/api/v1/fuel-records/{$id}/review", ['decision' => 'reject', 'notes' => 'x'])
            ->assertStatus(422)->assertJsonPath('code', 'ALREADY_REVIEWED');
    }

    public function test_nobody_reviews_their_own_submission(): void
    {
        [$company, $admin] = [$this->company, $this->userWithRole(Role::CompanyAdmin, $this->company)];
        $this->actingAsUser($admin);
        $id = $this->post('/api/v1/fuel-records', [
            'vehicle_id' => $this->vehicle->id, 'quantity_l' => 40, 'unit_price' => 1.6, 'odometer' => 10100, 'payment_method' => 'COMPANY_CARD',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/fuel-records/{$id}/review", ['decision' => 'approve'])
            ->assertStatus(422)->assertJsonPath('code', 'SELF_APPROVAL');
    }

    public function test_rejection_needs_a_reason(): void
    {
        $this->runningTrip();
        $id = $this->driverFill()->json('data.id');
        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/fuel-records/{$id}/review", ['decision' => 'reject'])->assertStatus(422);
        $this->postJson("/api/v1/fuel-records/{$id}/review", ['decision' => 'reject', 'notes' => 'Receipt unreadable'])
            ->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());
    }

    public function test_anomalies_are_flagged(): void
    {
        $this->inTenant($this->company, fn () => $this->vehicle->forceFill(['tank_capacity_l' => 50])->save());
        $this->runningTrip();

        $flags = collect($this->driverFill(['quantity_l' => 80, 'fuel_type' => 'GASOLINE'])->assertCreated()->json('data.anomalies'))->pluck('code');
        $this->assertContains('OVER_CAPACITY', $flags);
        $this->assertContains('FUEL_TYPE_MISMATCH', $flags);

        $flags = collect($this->driverFill(['odometer' => 10500])->assertCreated()->json('data.anomalies'))->pluck('code');
        $this->assertContains('RAPID_REFILL', $flags);
    }

    public function test_consumption_is_computed_between_full_fills(): void
    {
        $this->runningTrip();
        $this->driverFill(['odometer' => 10000 + 100, 'filled_at' => now()->subDays(2)->toIso8601String()])->assertCreated();
        $this->driverFill(['odometer' => 10100 + 500, 'quantity_l' => 20, 'full_tank' => false, 'filled_at' => now()->subDay()->toIso8601String()])->assertCreated();
        // 20 + 30 litres over 1000 km → 5 L/100km
        $this->driverFill(['odometer' => 11100, 'quantity_l' => 30])->assertCreated()->assertJsonPath('data.consumption_l_100km', 5.0);
    }

    public function test_drivers_only_see_their_own_records_and_cannot_review(): void
    {
        $this->runningTrip();
        $id = $this->driverFill()->json('data.id');
        $this->getJson('/api/v1/fuel-records')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/fuel-records/{$id}/review", ['decision' => 'approve'])->assertForbidden();
        $this->getJson('/api/v1/fuel-records/analytics')->assertForbidden();
    }

    public function test_analytics_counts_only_approved_records(): void
    {
        $this->runningTrip();
        $a = $this->driverFill()->json('data.id');
        $this->driverFill(['odometer' => 10900, 'filled_at' => now()->subMinutes(1)->toIso8601String()]);

        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/fuel-records/{$a}/review", ['decision' => 'approve'])->assertOk();

        $this->getJson('/api/v1/fuel-records/analytics')->assertOk()
            ->assertJsonPath('data.totals.fills', 1)
            ->assertJsonPath('data.totals.cost', 90.0)
            ->assertJsonPath('data.totals.pending_review', 1);
    }

    public function test_other_tenants_cannot_see_fuel_records(): void
    {
        $this->runningTrip();
        $id = $this->driverFill()->json('data.id');
        [, $outsider] = $this->tenant(Role::Accountant);
        $this->actingAsUser($outsider);
        $this->getJson("/api/v1/fuel-records/{$id}")->assertNotFound();
    }
}
