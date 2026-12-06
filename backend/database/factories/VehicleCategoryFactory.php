<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Company;
use App\Models\VehicleCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleCategory> */
class VehicleCategoryFactory extends Factory
{
    protected $model = VehicleCategory::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->word().' trucks',
            'type' => 'TRUCK',
            'license_category' => 'C',
            'is_active' => true,
        ];
    }
}
