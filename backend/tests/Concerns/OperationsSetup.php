<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;

/**
 * A company with a dispatcher, a driver with a portal login and a truck.
 * Document blocking is off by default so tests focus on the rule at hand.
 */
trait OperationsSetup
{
    protected Company $company;

    protected User $dispatcher;

    protected User $driverUser;

    protected Driver $driver;

    protected Vehicle $vehicle;

    protected function setUpOperations(bool $blockOnDocuments = false): void
    {
        [$this->company, $this->dispatcher] = $this->tenant(Role::Dispatcher);
        $this->driverUser = $this->userWithRole(Role::Driver, $this->company);

        $this->inTenant($this->company, function () use ($blockOnDocuments) {
            CompanySetting::query()->update(['block_assignment_on_expired_documents' => $blockOnDocuments]);
            $category = VehicleCategory::query()->where('type', 'TRUCK')->firstOrFail(); // licence C1
            $this->vehicle = Vehicle::factory()->create(['company_id' => $this->company->id, 'vehicle_category_id' => $category->id, 'capacity_kg' => 5000]);
            $this->driver = Driver::factory()->create(['company_id' => $this->company->id, 'license_categories' => ['C']]);
            $this->driver->forceFill(['user_id' => $this->driverUser->id])->save();
        });
    }

    protected function newTrip(array $attributes = []): Trip
    {
        return $this->inTenant($this->company, fn () => Trip::factory()->create(['company_id' => $this->company->id, ...$attributes]));
    }

    protected function newDriver(array $attributes = []): Driver
    {
        return $this->inTenant($this->company, fn () => Driver::factory()->create(['company_id' => $this->company->id, 'license_categories' => ['C'], ...$attributes]));
    }

    protected function newVehicle(array $attributes = []): Vehicle
    {
        return $this->inTenant($this->company, fn () => Vehicle::factory()->create([
            'company_id' => $this->company->id,
            'vehicle_category_id' => $this->vehicle->vehicle_category_id,
            ...$attributes,
        ]));
    }

    protected function assign(Trip $trip, ?Driver $driver = null, ?Vehicle $vehicle = null): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/v1/trips/{$trip->id}/assign", [
            'driver_id' => ($driver ?? $this->driver)->id,
            'vehicle_id' => ($vehicle ?? $this->vehicle)->id,
        ]);
    }
}
