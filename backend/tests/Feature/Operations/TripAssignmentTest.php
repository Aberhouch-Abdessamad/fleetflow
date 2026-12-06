<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Enums\DriverStatus;
use App\Enums\TripStatus;
use App\Enums\VehicleStatus;
use App\Notifications\FleetNotification;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class TripAssignmentTest extends TestCase
{
    use OperationsSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->setUpOperations();
        $this->actingAsUser($this->dispatcher);
    }

    public function test_assignment_marks_resources_assigned_and_notifies_driver(): void
    {
        $trip = $this->newTrip();

        $this->assign($trip)->assertOk()
            ->assertJsonPath('data.status', 'ASSIGNED')
            ->assertJsonPath('data.driver.id', $this->driver->id)
            ->assertJsonPath('data.vehicle.id', $this->vehicle->id);

        $this->assertSame(VehicleStatus::Assigned, $this->vehicle->fresh()->status);
        $this->assertSame(DriverStatus::Assigned, $this->driver->fresh()->status);
        Notification::assertSentTo($this->driverUser, FleetNotification::class);
    }

    public function test_driver_cannot_be_double_booked_on_overlapping_trips(): void
    {
        $first = $this->newTrip();
        $second = $this->newTrip(['planned_departure_at' => $first->planned_departure_at->copy()->addHours(2), 'expected_arrival_at' => $first->expected_arrival_at->copy()->addHours(2)]);

        $this->assign($first)->assertOk();
        $this->assign($second, vehicle: $this->newVehicle())
            ->assertStatus(422)
            ->assertJsonPath('code', 'ASSIGNMENT_BLOCKED')
            ->assertJsonValidationErrors('driver_id');
    }

    public function test_vehicle_cannot_be_double_booked_but_back_to_back_trips_are_fine(): void
    {
        $first = $this->newTrip();
        $overlap = $this->newTrip(['planned_departure_at' => $first->planned_departure_at->copy()->addHour(), 'expected_arrival_at' => $first->expected_arrival_at->copy()->addHour()]);
        $later = $this->newTrip(['planned_departure_at' => $first->expected_arrival_at, 'expected_arrival_at' => $first->expected_arrival_at->copy()->addHours(3)]);

        $this->assign($first)->assertOk();
        $this->assign($overlap, driver: $this->newDriver())->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->assign($later)->assertOk();
    }

    public function test_sequential_competing_assignments_only_one_succeeds(): void
    {
        // Simulates two dispatchers: the second request runs after the first commits
        // (row locks serialise them in MySQL) and must see the first booking.
        $tripA = $this->newTrip();
        $tripB = $this->newTrip();

        $responses = [$this->assign($tripA), $this->assign($tripB)];
        $statuses = array_map(fn ($r) => $r->status(), $responses);
        sort($statuses);

        $this->assertSame([200, 422], $statuses);
    }

    public function test_suspended_driver_and_maintenance_vehicle_are_blocked(): void
    {
        $trip = $this->newTrip();
        $suspended = $this->newDriver(['status' => DriverStatus::Suspended]);
        $inWorkshop = $this->newVehicle(['status' => VehicleStatus::Maintenance]);

        $this->assign($trip, driver: $suspended)->assertStatus(422)->assertJsonFragment(['Driver is suspended']);
        $this->assign($trip, vehicle: $inWorkshop)->assertStatus(422)->assertJsonFragment(['Vehicle is under maintenance']);
    }

    public function test_licence_category_and_capacity_are_enforced(): void
    {
        $trip = $this->newTrip(['cargo_weight_kg' => 8000]);
        $this->assign($trip)->assertStatus(422)->assertJsonValidationErrors('vehicle_id');

        $light = $this->newTrip(['cargo_weight_kg' => 100]);
        $carDriver = $this->newDriver(['license_categories' => ['B']]);
        $this->assign($light, driver: $carDriver)->assertStatus(422)->assertJsonFragment(['Licence category C1 is required for this vehicle']);
    }

    public function test_expired_licence_before_trip_end_blocks(): void
    {
        $trip = $this->newTrip(['planned_departure_at' => now()->addDays(10), 'expected_arrival_at' => now()->addDays(10)->addHours(4)]);
        $expiring = $this->newDriver(['license_expiry' => now()->addDays(5)->toDateString()]);

        $this->assign($trip, driver: $expiring)->assertStatus(422)->assertJsonFragment(['Driving licence expires before the trip ends']);
    }

    public function test_missing_documents_block_when_company_policy_requires(): void
    {
        $this->inTenant($this->company, fn () => \App\Models\CompanySetting::query()->update(['block_assignment_on_expired_documents' => true]));

        $this->assign($this->newTrip())->assertStatus(422)->assertJsonFragment(['Insurance is missing']);
    }

    public function test_driver_accepts_and_other_driver_cannot_respond(): void
    {
        $trip = $this->newTrip();
        $this->assign($trip)->assertOk();

        $intruder = $this->userWithRole(\App\Enums\Role::Driver, $this->company);
        $this->actingAsUser($intruder);
        $this->postJson("/api/v1/driver/trips/{$trip->id}/accept")->assertForbidden();

        $this->actingAsUser($this->driverUser);
        $this->postJson("/api/v1/driver/trips/{$trip->id}/accept")->assertOk()->assertJsonPath('data.status', 'ACCEPTED');
        $this->postJson("/api/v1/driver/trips/{$trip->id}/accept")->assertStatus(422)->assertJsonPath('code', 'NO_PENDING_ASSIGNMENT');
    }

    public function test_rejection_requires_reason_and_releases_resources(): void
    {
        $trip = $this->newTrip();
        $this->assign($trip)->assertOk();
        $this->actingAsUser($this->driverUser);

        $this->postJson("/api/v1/driver/trips/{$trip->id}/reject")->assertStatus(422);
        $this->postJson("/api/v1/driver/trips/{$trip->id}/reject", ['reason' => 'On leave that day'])
            ->assertOk()->assertJsonPath('data.status', 'REJECTED');

        $this->assertSame(VehicleStatus::Available, $this->vehicle->fresh()->status);
        $this->assertSame(DriverStatus::Available, $this->driver->fresh()->status);
        $this->assertNull($trip->fresh()->driver_id);
    }

    public function test_cancellation_releases_resources_and_invalid_transitions_fail(): void
    {
        $trip = $this->newTrip();
        $this->assign($trip)->assertOk();

        $this->postJson("/api/v1/trips/{$trip->id}/cancel", ['reason' => 'Customer postponed'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->assertSame(VehicleStatus::Available, $this->vehicle->fresh()->status);

        $this->postJson("/api/v1/trips/{$trip->id}/schedule")->assertStatus(422)->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
        $this->assign($trip)->assertStatus(422)->assertJsonPath('code', 'TRIP_NOT_ASSIGNABLE');
    }

    public function test_cross_company_driver_cannot_be_assigned_and_trips_are_isolated(): void
    {
        $trip = $this->newTrip();
        [$other] = $this->tenant();
        $foreignDriver = $this->inTenant($other, fn () => \App\Models\Driver::factory()->create(['company_id' => $other->id]));

        $this->postJson("/api/v1/trips/{$trip->id}/assign", ['driver_id' => $foreignDriver->id, 'vehicle_id' => $this->vehicle->id])
            ->assertStatus(422)->assertJsonValidationErrors('driver_id');

        [, $outsider] = $this->tenant(\App\Enums\Role::Dispatcher);
        $this->actingAsUser($outsider);
        $this->getJson("/api/v1/trips/{$trip->id}")->assertNotFound();
        $this->assertSame(TripStatus::Scheduled, $trip->fresh()->status);
    }

    public function test_driver_role_without_trips_view_cannot_list_trips(): void
    {
        $this->actingAsUser($this->driverUser);
        $this->getJson('/api/v1/trips')->assertForbidden();
        $this->getJson('/api/v1/driver/trips?scope=upcoming')->assertOk();
    }
}
