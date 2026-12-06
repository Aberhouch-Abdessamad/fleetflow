<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Enums\DriverStatus;
use App\Enums\OrderStatus;
use App\Enums\VehicleStatus;
use App\Models\InspectionTemplate;
use App\Models\MaintenanceRequest;
use App\Models\Order;
use App\Models\Trip;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class TripExecutionTest extends TestCase
{
    use OperationsSetup;

    /** 1×1 transparent PNG, as produced by the signature pad. */
    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->setUpOperations();
    }

    /** Trip with one order, assigned and accepted by the driver. */
    private function acceptedTrip(): Trip
    {
        $this->order = $this->inTenant($this->company, fn () => Order::factory()->create(['company_id' => $this->company->id, 'cargo_weight_kg' => 800]));

        $this->actingAsUser($this->dispatcher);
        $tripId = $this->postJson('/api/v1/trips', [
            'origin_address' => 'Depot', 'destination_address' => 'Rabat',
            'planned_departure_at' => now()->addHour()->toIso8601String(),
            'expected_arrival_at' => now()->addHours(5)->toIso8601String(),
            'order_ids' => [$this->order->id], 'schedule' => true,
        ])->assertCreated()->json('data.id');
        $trip = Trip::query()->withoutGlobalScopes()->findOrFail($tripId);
        $this->assign($trip)->assertOk();

        $this->actingAsUser($this->driverUser);
        $this->postJson("/api/v1/driver/trips/{$tripId}/accept")->assertOk();

        return $trip->fresh();
    }

    /** @return array<int, array<string, mixed>> */
    private function checklist(Trip $trip, string $type, ?string $failLabelContains = null): array
    {
        $template = $this->inTenant($this->company, fn () => InspectionTemplate::query()->with('items')->where('type', $type)->firstOrFail());

        return $template->items->map(function ($item) use ($failLabelContains) {
            $fail = $failLabelContains !== null && str_contains($item->label, $failLabelContains);

            return array_filter([
                'template_item_id' => $item->id,
                'result' => $fail ? 'FAIL' : 'PASS',
                'comment' => $fail ? 'Worn out' : null,
                'photos' => $fail ? [UploadedFile::fake()->image('fail.jpg')] : null,
            ]);
        })->values()->all();
    }

    private function inspect(Trip $trip, string $type, ?string $fail = null): \Illuminate\Testing\TestResponse
    {
        return $this->post("/api/v1/driver/trips/{$trip->id}/inspections", [
            'type' => $type, 'items' => $this->checklist($trip, $type, $fail),
        ], ['Accept' => 'application/json']);
    }

    public function test_full_trip_lifecycle(): void
    {
        $trip = $this->acceptedTrip();
        $stopId = $trip->stops()->withoutGlobalScopes()->value('id');

        $this->postJson("/api/v1/driver/trips/{$trip->id}/start", ['departure_mileage' => 10100])
            ->assertStatus(422)->assertJsonPath('code', 'PRE_TRIP_INSPECTION_REQUIRED');

        $this->inspect($trip, 'PRE_TRIP')->assertCreated()->assertJsonPath('data.status', 'PASSED');

        $this->postJson("/api/v1/driver/trips/{$trip->id}/start", ['departure_mileage' => 9000])
            ->assertStatus(422)->assertJsonPath('code', 'MILEAGE_REGRESSION');
        $this->postJson("/api/v1/driver/trips/{$trip->id}/start", ['departure_mileage' => 10100])
            ->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');

        $this->assertSame(VehicleStatus::OnTrip, $this->vehicle->fresh()->status);
        $this->assertSame(DriverStatus::OnDuty, $this->driver->fresh()->status);
        $this->assertSame(OrderStatus::InTransit, $this->order->fresh()->status);

        $this->postJson("/api/v1/driver/trips/{$trip->id}/finish", ['arrival_mileage' => 10300])
            ->assertStatus(422)->assertJsonPath('code', 'DELIVERIES_PENDING');

        $this->postJson("/api/v1/driver/trips/{$trip->id}/stops/{$stopId}/arrive")->assertOk();
        $this->assertSame(OrderStatus::OutForDelivery, $this->order->fresh()->status);

        // Proof of delivery is mandatory.
        $this->postJson("/api/v1/driver/trips/{$trip->id}/stops/{$stopId}/delivery", ['result' => 'DELIVERED', 'recipient_name' => 'Mr. Alami'])
            ->assertStatus(422)->assertJsonPath('code', 'EVIDENCE_REQUIRED');
        $this->postJson("/api/v1/driver/trips/{$trip->id}/stops/{$stopId}/delivery", ['result' => 'DELIVERED', 'recipient_name' => 'Mr. Alami', 'signature' => self::SIGNATURE])
            ->assertOk()->assertJsonPath('data.status', 'DELIVERED');
        $this->assertSame(OrderStatus::Delivered, $this->order->fresh()->status);

        $this->postJson("/api/v1/driver/trips/{$trip->id}/finish", ['arrival_mileage' => 10300])
            ->assertStatus(422)->assertJsonPath('code', 'POST_TRIP_INSPECTION_REQUIRED');
        $this->inspect($trip, 'POST_TRIP')->assertCreated();

        $this->postJson("/api/v1/driver/trips/{$trip->id}/finish", ['arrival_mileage' => 10050])
            ->assertStatus(422)->assertJsonPath('code', 'MILEAGE_REGRESSION');
        $this->postJson("/api/v1/driver/trips/{$trip->id}/finish", ['arrival_mileage' => 10300])
            ->assertOk()->assertJsonPath('data.status', 'COMPLETED')->assertJsonPath('data.distance_driven_km', 200);

        $this->assertSame(VehicleStatus::Available, $this->vehicle->fresh()->status);
        $this->assertSame(DriverStatus::Available, $this->driver->fresh()->status);
        $this->assertSame(10300, $this->vehicle->fresh()->current_mileage);
    }

    public function test_critical_inspection_failure_blocks_trip_and_opens_maintenance(): void
    {
        $trip = $this->acceptedTrip();

        $this->inspect($trip, 'PRE_TRIP', 'Brakes')->assertCreated()->assertJsonPath('data.status', 'FAILED');

        $this->assertSame(VehicleStatus::OutOfService, $this->vehicle->fresh()->status);
        $this->assertTrue($this->inTenant($this->company, fn () => MaintenanceRequest::query()->where('vehicle_id', $this->vehicle->id)->where('source', 'INSPECTION')->exists()));

        $this->postJson("/api/v1/driver/trips/{$trip->id}/start", ['departure_mileage' => 10100])
            ->assertStatus(422)->assertJsonPath('code', 'PRE_TRIP_INSPECTION_FAILED');

        // The vehicle cannot be returned to service while the critical issue is open.
        $this->actingAsUser($this->userWithRole(\App\Enums\Role::FleetManager, $this->company));
        $this->postJson("/api/v1/vehicles/{$this->vehicle->id}/status", ['status' => 'AVAILABLE'])
            ->assertStatus(422)->assertJsonPath('code', 'VEHICLE_NOT_READY');
    }

    public function test_failed_item_needs_comment_and_photo_when_critical(): void
    {
        $trip = $this->acceptedTrip();
        $items = $this->checklist($trip, 'PRE_TRIP', 'Brakes');
        foreach ($items as &$item) {
            unset($item['photos']);
        }

        $this->post("/api/v1/driver/trips/{$trip->id}/inspections", ['type' => 'PRE_TRIP', 'items' => $items], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'PHOTO_REQUIRED');
    }

    public function test_only_the_assigned_driver_can_execute(): void
    {
        $trip = $this->acceptedTrip();
        $this->actingAsUser($this->userWithRole(\App\Enums\Role::Driver, $this->company));

        $this->postJson("/api/v1/driver/trips/{$trip->id}/start", ['departure_mileage' => 10100])->assertForbidden();
        $this->postJson("/api/v1/driver/trips/{$trip->id}/locations", ['points' => [['latitude' => 33.5, 'longitude' => -7.6, 'recorded_at' => now()->toIso8601String()]]])->assertForbidden();
    }

    public function test_failed_delivery_requires_reason_and_order_becomes_failed(): void
    {
        $this->inTenant($this->company, fn () => \App\Models\CompanySetting::query()->update(['require_pre_trip_inspection' => false]));
        $trip = $this->acceptedTrip();
        $stopId = $trip->stops()->withoutGlobalScopes()->value('id');
        $this->postJson("/api/v1/driver/trips/{$trip->id}/start", ['departure_mileage' => 10100])->assertOk();

        $this->postJson("/api/v1/driver/trips/{$trip->id}/stops/{$stopId}/delivery", ['result' => 'FAILED'])->assertStatus(422);
        $this->postJson("/api/v1/driver/trips/{$trip->id}/stops/{$stopId}/delivery", ['result' => 'FAILED', 'failure_reason' => 'Customer absent'])->assertOk();

        $this->assertSame(OrderStatus::Failed, $this->order->fresh()->status);
        $this->postJson("/api/v1/driver/trips/{$trip->id}/finish", ['arrival_mileage' => 10150])->assertOk();
    }
}
