<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Enums\TripStatus;
use App\Models\CompanySetting;
use App\Models\MaintenanceRequest;
use App\Models\TrackingAlert;
use App\Models\Trip;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use OperationsSetup;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Event::fake([\App\Events\VehicleLocationUpdated::class, \App\Events\TrackingAlertRaised::class]);
        $this->setUpOperations();
        $this->inTenant($this->company, fn () => CompanySetting::query()->update(['require_pre_trip_inspection' => false]));

        $this->trip = $this->newTrip([
            'planned_departure_at' => now()->addMinutes(5), 'expected_arrival_at' => now()->addHours(3),
            'origin_latitude' => 33.5731, 'origin_longitude' => -7.5898, 'destination_latitude' => 34.0209, 'destination_longitude' => -6.8416,
        ]);
        $this->actingAsUser($this->dispatcher);
        $this->assign($this->trip)->assertOk();
        $this->actingAsUser($this->driverUser);
        $this->postJson("/api/v1/driver/trips/{$this->trip->id}/accept")->assertOk();
        $this->postJson("/api/v1/driver/trips/{$this->trip->id}/start", ['departure_mileage' => 10010])->assertOk();
    }

    public function test_locations_are_stored_and_speeding_raises_an_alert(): void
    {
        $this->postJson("/api/v1/driver/trips/{$this->trip->id}/locations", ['points' => [
            ['latitude' => 33.60, 'longitude' => -7.55, 'speed_kmh' => 70, 'recorded_at' => now()->subSeconds(60)->toIso8601String()],
            ['latitude' => 33.61, 'longitude' => -7.54, 'speed_kmh' => 130, 'recorded_at' => now()->toIso8601String()],
            ['latitude' => 10.0, 'longitude' => 10.0, 'recorded_at' => now()->subDays(2)->toIso8601String()], // stale: rejected
        ]])->assertOk()->assertJsonPath('data.accepted', 2)->assertJsonPath('data.rejected', 1);

        $this->assertTrue($this->inTenant($this->company, fn () => TrackingAlert::query()->where('type', 'SPEEDING')->where('is_demo', false)->exists()));
        Event::assertDispatched(\App\Events\VehicleLocationUpdated::class);

        $this->actingAsUser($this->dispatcher);
        $this->getJson('/api/v1/tracking/live')->assertOk()->assertJsonPath('data.0.location.is_demo', false);
    }

    public function test_route_deviation_is_detected(): void
    {
        $this->postJson("/api/v1/driver/trips/{$this->trip->id}/locations", ['points' => [
            ['latitude' => 32.0, 'longitude' => -5.0, 'speed_kmh' => 60, 'recorded_at' => now()->toIso8601String()],
        ]])->assertOk();

        $this->assertTrue($this->inTenant($this->company, fn () => TrackingAlert::query()->where('type', 'ROUTE_DEVIATION')->exists()));
    }

    public function test_demo_mode_is_off_by_default_and_points_are_flagged_when_on(): void
    {
        $this->actingAsUser($this->dispatcher);
        $this->postJson("/api/v1/tracking/trips/{$this->trip->id}/demo-step")->assertStatus(422)->assertJsonPath('code', 'DEMO_MODE_DISABLED');

        $this->inTenant($this->company, fn () => CompanySetting::query()->firstOrFail()->forceFill(['tracking' => ['demo_mode' => true]])->save());
        $this->postJson("/api/v1/tracking/trips/{$this->trip->id}/demo-step")->assertOk()->assertJsonPath('data.is_demo', true);
        $this->getJson('/api/v1/tracking/live')->assertJsonPath('data.0.location.is_demo', true);
    }

    public function test_signal_loss_alert_after_silence(): void
    {
        $this->travel(30)->minutes();
        $this->artisan('fleetflow:monitor-trips')->assertSuccessful();

        $this->assertTrue($this->inTenant($this->company, fn () => TrackingAlert::query()->where('type', 'SIGNAL_LOSS')->whereNull('resolved_at')->exists()));
    }

    public function test_breakdown_incident_delays_trip_and_requests_maintenance(): void
    {
        $this->postJson('/api/v1/incidents', [
            'trip_id' => $this->trip->id, 'type' => 'BREAKDOWN', 'severity' => 'HIGH', 'description' => 'Engine overheating on the highway',
        ])->assertCreated()->assertJsonPath('data.type', 'BREAKDOWN');

        $this->assertSame(TripStatus::Delayed, $this->trip->fresh()->status);
        $this->assertTrue($this->inTenant($this->company, fn () => MaintenanceRequest::query()->where('source', 'INCIDENT')->exists()));

        // Dispatcher aborts the trip: the vehicle stays out of service until the breakdown is resolved.
        $this->actingAsUser($this->dispatcher);
        $this->postJson("/api/v1/trips/{$this->trip->id}/fail", ['reason' => 'Vehicle broke down'])->assertOk()->assertJsonPath('data.status', 'FAILED');
        $this->assertSame(\App\Enums\VehicleStatus::OutOfService, $this->vehicle->fresh()->status);
    }

    public function test_locations_rejected_when_trip_not_running_and_isolated_between_companies(): void
    {
        $other = $this->newTrip();
        $this->postJson("/api/v1/driver/trips/{$other->id}/locations", ['points' => [['latitude' => 1, 'longitude' => 1, 'recorded_at' => now()->toIso8601String()]]])->assertForbidden();

        [, $outsider] = $this->tenant(\App\Enums\Role::Dispatcher);
        $this->actingAsUser($outsider);
        $this->getJson("/api/v1/tracking/trips/{$this->trip->id}")->assertNotFound();
        $this->getJson('/api/v1/tracking/live')->assertOk()->assertJsonCount(0, 'data');
    }
}
