<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DriverStatus;
use App\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Driver> */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'phone' => '+212600000001',
            'license_number' => strtoupper(fake()->unique()->bothify('LIC-#######')),
            'license_categories' => ['B', 'C', 'CE'],
            'license_expiry' => now()->addYears(3)->toDateString(),
            'status' => DriverStatus::Available,
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => DriverStatus::Inactive, 'approved_at' => null]);
    }
}
