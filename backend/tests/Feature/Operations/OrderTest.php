<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Notifications\OrderStatusNotification;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use OperationsSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->setUpOperations();
        $this->actingAsUser($this->dispatcher);
    }

    private function customer(): Customer
    {
        return $this->inTenant($this->company, fn () => Customer::factory()->create(['company_id' => $this->company->id, 'email' => 'buyer@example.test']));
    }

    public function test_order_with_items_derives_weight_and_tracks_history(): void
    {
        $customer = $this->customer();

        $response = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'pickup_address' => 'Depot',
            'delivery_address' => '12 Rue Test, Rabat',
            'items' => [
                ['description' => 'Pallet A', 'quantity' => 2, 'unit_weight_kg' => 150],
                ['description' => 'Box', 'quantity' => 4, 'unit_weight_kg' => 12.5],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.cargo_weight_kg', 350.0)
            ->assertJsonPath('data.quantity', 6);

        $id = $response->json('data.id');
        $this->postJson("/api/v1/orders/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'CONFIRMED');
        $this->assertCount(2, $this->getJson("/api/v1/orders/{$id}")->json('data.history'));
        Notification::assertSentOnDemand(OrderStatusNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'buyer@example.test');
    }

    public function test_trip_planning_moves_orders_and_blocks_double_planning(): void
    {
        $order = $this->inTenant($this->company, fn () => Order::factory()->create(['company_id' => $this->company->id, 'cargo_weight_kg' => 1200]));

        $trip = $this->postJson('/api/v1/trips', [
            'origin_address' => 'Depot', 'destination_address' => 'Rabat',
            'planned_departure_at' => now()->addDay()->toIso8601String(),
            'expected_arrival_at' => now()->addDay()->addHours(3)->toIso8601String(),
            'order_ids' => [$order->id], 'schedule' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'SCHEDULED')
            ->assertJsonPath('data.cargo_weight_kg', 1200.0)
            ->assertJsonCount(1, 'data.stops');

        $this->assertSame(OrderStatus::Assigned, $order->fresh()->status);

        $this->postJson('/api/v1/trips', [
            'origin_address' => 'Depot', 'destination_address' => 'Fes', 'order_ids' => [$order->id],
        ])->assertStatus(422)->assertJsonPath('code', 'ORDER_NOT_PLANNABLE');

        $this->deleteJson('/api/v1/trips/'.$trip->json('data.id')."/orders/{$order->id}")->assertOk();
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
    }

    public function test_pending_order_cannot_be_planned_and_cancelled_order_is_final(): void
    {
        $order = $this->inTenant($this->company, fn () => Order::factory()->create(['company_id' => $this->company->id, 'status' => OrderStatus::Pending]));
        $trip = $this->newTrip();

        $this->postJson("/api/v1/trips/{$trip->id}/orders", ['order_ids' => [$order->id]])->assertStatus(422);

        $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'Customer cancelled'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->postJson("/api/v1/orders/{$order->id}/confirm")->assertStatus(422)->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
    }

    public function test_public_tracking_is_limited_and_token_based(): void
    {
        $order = $this->inTenant($this->company, fn () => Order::factory()->create(['company_id' => $this->company->id, 'delivery_contact_phone' => '+212600000999']));

        $this->getJson('/api/v1/public/track/'.$order->tracking_token)
            ->assertOk()
            ->assertJsonPath('data.reference', $order->reference)
            ->assertJsonMissingPath('data.delivery_contact_phone')
            ->assertJsonMissingPath('data.customer');

        $this->getJson('/api/v1/public/track/'.str_repeat('a', 40))->assertNotFound();
        $this->getJson('/api/v1/public/track/short')->assertNotFound();
    }

    public function test_orders_are_tenant_isolated(): void
    {
        $order = $this->inTenant($this->company, fn () => Order::factory()->create(['company_id' => $this->company->id]));
        [, $outsider] = $this->tenant(\App\Enums\Role::Dispatcher);
        $this->actingAsUser($outsider);

        $this->getJson("/api/v1/orders/{$order->id}")->assertNotFound();
        $this->postJson("/api/v1/orders/{$order->id}/cancel", ['reason' => 'nope'])->assertNotFound();
    }
}
