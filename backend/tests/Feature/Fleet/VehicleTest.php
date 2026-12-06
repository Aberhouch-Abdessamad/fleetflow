<?php

declare(strict_types=1);

namespace Tests\Feature\Fleet;

use App\Enums\Role;
use App\Enums\VehicleStatus;
use App\Models\Company;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleTest extends TestCase
{
    private Company $company;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->company, $this->manager] = $this->tenant(Role::FleetManager);
    }

    private function categoryId(): int
    {
        return $this->inTenant($this->company, fn () => VehicleCategory::query()->where('type', 'TRUCK')->value('id'));
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'registration_number' => '12345-a-6',
            'name' => 'Truck 1',
            'vehicle_category_id' => $this->categoryId(),
            'brand' => 'Volvo',
            'model' => 'FH16',
            'manufacturing_year' => 2021,
            'vin' => 'YV2RT40A5LB123456',
            'fuel_type' => 'DIESEL',
            'capacity_kg' => 18000,
            'current_mileage' => 54000,
        ], $overrides);
    }

    public function test_vehicle_is_created_inactive_with_initial_mileage(): void
    {
        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/vehicles', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.registration_number', '12345-A-6')
            ->assertJsonPath('data.status', 'INACTIVE')
            ->assertJsonPath('data.current_mileage', 54000);

        $this->assertDatabaseHas('odometer_readings', ['reading' => 54000, 'source' => 'INITIAL']);
    }

    public function test_registration_is_unique_per_company_and_vin_platform_wide(): void
    {
        $this->actingAsUser($this->manager);
        $this->postJson('/api/v1/vehicles', $this->payload())->assertCreated();

        $this->postJson('/api/v1/vehicles', $this->payload(['vin' => 'YV2RT40A5LB654321']))
            ->assertStatus(422)->assertJsonValidationErrors('registration_number');

        // Another company may reuse the plate, but never the VIN.
        [$other, $otherManager] = $this->tenant(Role::FleetManager);
        $this->actingAsUser($otherManager);
        $otherCategory = $this->inTenant($other, fn () => VehicleCategory::query()->value('id'));

        $this->postJson('/api/v1/vehicles', $this->payload(['vehicle_category_id' => $otherCategory, 'vin' => 'YV2RT40A5LB999999']))->assertCreated();
        $this->postJson('/api/v1/vehicles', $this->payload(['registration_number' => 'X-1', 'vehicle_category_id' => $otherCategory]))
            ->assertStatus(422)->assertJsonValidationErrors('vin');
    }

    public function test_activation_requires_valid_mandatory_documents(): void
    {
        $this->actingAsUser($this->manager);
        $id = $this->postJson('/api/v1/vehicles', $this->payload())->json('data.id');

        $this->postJson("/api/v1/vehicles/{$id}/status", ['status' => 'AVAILABLE'])
            ->assertStatus(422)->assertJsonPath('code', 'VEHICLE_NOT_READY');

        foreach (['VEHICLE_REGISTRATION', 'INSURANCE', 'TECHNICAL_INSPECTION'] as $type) {
            $doc = $this->post("/api/v1/vehicles/{$id}/documents", [
                'type' => $type,
                'expiry_date' => now()->addYear()->toDateString(),
                'file' => UploadedFile::fake()->create("{$type}.pdf", 50, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertCreated();

            $versionId = $doc->json('data.pending_version.id');
            $this->postJson("/api/v1/document-versions/{$versionId}/verify")->assertOk()->assertJsonPath('data.status', 'VALID');
        }

        $this->postJson("/api/v1/vehicles/{$id}/status", ['status' => 'AVAILABLE'])
            ->assertOk()->assertJsonPath('data.status', 'AVAILABLE');
    }

    public function test_operational_statuses_cannot_be_set_manually(): void
    {
        $vehicle = $this->inTenant($this->company, fn () => Vehicle::factory()->create(['company_id' => $this->company->id]));
        $this->actingAsUser($this->manager);

        $this->postJson("/api/v1/vehicles/{$vehicle->id}/status", ['status' => 'MAINTENANCE'])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
        $this->postJson("/api/v1/vehicles/{$vehicle->id}/status", ['status' => 'OUT_OF_SERVICE', 'reason' => 'Damaged mirror'])
            ->assertOk()->assertJsonPath('data.status', 'OUT_OF_SERVICE');
    }

    public function test_mileage_cannot_go_backwards_or_jump_implausibly(): void
    {
        $vehicle = $this->inTenant($this->company, fn () => Vehicle::factory()->create(['company_id' => $this->company->id, 'current_mileage' => 10000]));
        $this->actingAsUser($this->manager);

        $this->postJson("/api/v1/vehicles/{$vehicle->id}/mileage", ['reading' => 9000])
            ->assertStatus(422)->assertJsonPath('code', 'MILEAGE_REGRESSION');
        $this->postJson("/api/v1/vehicles/{$vehicle->id}/mileage", ['reading' => 500000])
            ->assertStatus(422)->assertJsonPath('code', 'MILEAGE_IMPLAUSIBLE');
        $this->postJson("/api/v1/vehicles/{$vehicle->id}/mileage", ['reading' => 10450])->assertCreated();

        $this->assertSame(10450, $vehicle->fresh()->current_mileage);
    }

    public function test_mileage_cannot_be_edited_directly(): void
    {
        $vehicle = $this->inTenant($this->company, fn () => Vehicle::factory()->create(['company_id' => $this->company->id]));
        $this->actingAsUser($this->manager);

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", ['current_mileage' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('current_mileage');
    }

    public function test_viewer_cannot_manage_and_other_company_gets_404(): void
    {
        $vehicle = $this->inTenant($this->company, fn () => Vehicle::factory()->create(['company_id' => $this->company->id]));

        $this->actingAsUser($this->userWithRole(Role::Viewer, $this->company));
        $this->getJson("/api/v1/vehicles/{$vehicle->id}")->assertOk();
        $this->putJson("/api/v1/vehicles/{$vehicle->id}", ['name' => 'X'])->assertForbidden();

        [, $outsider] = $this->tenant();
        $this->actingAsUser($outsider);
        $this->getJson("/api/v1/vehicles/{$vehicle->id}")->assertNotFound();
        $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_cross_company_category_cannot_be_used(): void
    {
        [$other] = $this->tenant();
        $foreignCategory = $this->inTenant($other, fn () => VehicleCategory::query()->value('id'));
        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/vehicles', $this->payload(['vehicle_category_id' => $foreignCategory]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_category_id');
    }

    public function test_assignment_blockers_reflect_status(): void
    {
        $vehicle = $this->inTenant($this->company, fn () => Vehicle::factory()->status(VehicleStatus::Maintenance)->create(['company_id' => $this->company->id]));
        $this->actingAsUser($this->manager);

        $blockers = $this->getJson("/api/v1/vehicles/{$vehicle->id}")->assertOk()->json('data.blockers');
        $this->assertContains('Vehicle is under maintenance', $blockers);
    }
}
