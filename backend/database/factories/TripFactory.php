<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TripStatus;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Trip> */
class TripFactory extends Factory
{
    protected $model = Trip::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reference' => 'TRP-'.Str::upper(Str::random(8)),
            'trip_type' => 'DELIVERY',
            'origin_address' => 'Depot, Casablanca',
            'destination_address' => 'Rabat',
            'planned_departure_at' => now()->addDay()->setTime(8, 0),
            'expected_arrival_at' => now()->addDay()->setTime(12, 0),
            'cargo_weight_kg' => 1000,
            'priority' => 'NORMAL',
            'status' => TripStatus::Scheduled,
        ];
    }

    public function window(string $from, string $to): static
    {
        return $this->state(['planned_departure_at' => $from, 'expected_arrival_at' => $to]);
    }
}
