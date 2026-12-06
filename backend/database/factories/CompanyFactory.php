<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'legal_name' => $name.' Ltd',
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'registration_number' => 'REG-'.fake()->unique()->numerify('######'),
            'email' => fake()->unique()->companyEmail(),
            'phone' => '+212600000000',
            'country' => 'MA',
            'city' => 'Casablanca',
            'address' => fake()->streetAddress(),
            'contact_person_name' => fake()->name(),
            'status' => CompanyStatus::Active,
            'submitted_at' => now(),
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state([
            'status' => CompanyStatus::Pending,
            'approved_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(['status' => CompanyStatus::Suspended, 'suspended_at' => now(), 'suspension_reason' => 'Test suspension']);
    }
}
