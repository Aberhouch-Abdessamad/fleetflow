<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => fn (array $a) => Customer::factory()->create(['company_id' => $a['company_id']])->id,
            'reference' => 'ORD-'.Str::upper(Str::random(8)),
            'tracking_token' => Str::random(40),
            'pickup_address' => 'Depot, Casablanca',
            'delivery_address' => fake()->streetAddress().', Rabat',
            'cargo_weight_kg' => 500,
            'quantity' => 1,
            'priority' => 'NORMAL',
            'status' => OrderStatus::Confirmed,
        ];
    }
}
