<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'vehicle_category_id' => fn (array $a) => VehicleCategory::factory()->create(['company_id' => $a['company_id']])->id,
            'registration_number' => strtoupper(fake()->unique()->bothify('##-???-##')),
            'name' => 'Truck '.fake()->unique()->numberBetween(1, 9999),
            'brand' => 'Volvo',
            'model' => 'FH',
            'manufacturing_year' => 2022,
            'fuel_type' => 'DIESEL',
            'capacity_kg' => 12000,
            'current_mileage' => 10000,
            'status' => VehicleStatus::Available,
        ];
    }

    public function status(VehicleStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
