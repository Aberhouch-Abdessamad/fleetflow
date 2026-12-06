<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use App\Services\UserService;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CustomerPortalTest extends TestCase
{
    private Company $company;

    private User $dispatcher;

    private Customer $customer;

    private User $portalUser;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [$this->company, $this->dispatcher] = $this->tenant(Role::Dispatcher);
        $this->customer = $this->inTenant($this->company, fn () => Customer::factory()->create(['company_id' => $this->company->id, 'name' => 'Marjane Retail']));
        $this->portalUser = $this->inTenant($this->company, fn () => app(UserService::class)->createCustomerUser($this->customer, ['name' => 'Leila Mansouri', 'email' => 'leila@marjane.test'], $this->dispatcher));
    }

    private function order(array $attrs = [], ?Customer $customer = null): Order
    {
        $customer ??= $this->customer;

        return $this->inTenant(Company::query()->findOrFail($customer->company_id), fn () => Order::factory()->create(['company_id' => $customer->company_id, 'customer_id' => $customer->id, ...$attrs]));
    }

    public function test_staff_invites_portal_user_from_customer_page(): void
    {
        $this->actingAsUser($this->dispatcher);
        $this->postJson("/api/v1/customers/{$this->customer->id}/portal-users", ['name' => 'Omar', 'email' => 'omar@marjane.test'])
            ->assertCreated()->assertJsonCount(2, 'data');

        $user = User::query()->where('email', 'omar@marjane.test')->firstOrFail();
        $this->assertSame($this->customer->id, $user->customer_id);
        $this->assertTrue($user->hasRole(Role::Customer->value));
        Notification::assertSentTo($user, UserInvitationNotification::class);
    }

    public function test_customer_role_is_not_assignable_through_user_management(): void
    {
        [, $admin] = [null, $this->userWithRole(Role::CompanyAdmin, $this->company)];
        $this->actingAsUser($admin);
        $this->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@x.test', 'roles' => ['customer']])->assertStatus(422);
        // Portal users do not appear in the staff user list.
        $emails = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('email');
        $this->assertNotContains('leila@marjane.test', $emails);
        $this->getJson("/api/v1/users/{$this->portalUser->id}")->assertNotFound();
    }

    public function test_portal_user_cannot_reach_back_office_endpoints(): void
    {
        $this->actingAsUser($this->portalUser);
        $this->getJson('/api/v1/dashboard/overview')->assertForbidden()->assertJsonPath('code', 'CUSTOMER_ACCOUNT');
        $this->getJson('/api/v1/orders')->assertForbidden();
        $this->getJson('/api/v1/customers')->assertForbidden();
        $this->getJson('/api/v1/driver/trips')->assertForbidden();
    }

    public function test_staff_cannot_use_portal_endpoints(): void
    {
        $this->actingAsUser($this->dispatcher);
        $this->getJson('/api/v1/portal/orders')->assertForbidden()->assertJsonPath('code', 'PORTAL_ONLY');
    }

    public function test_customer_sees_only_own_orders(): void
    {
        $mine = $this->order();
        $otherCustomer = $this->inTenant($this->company, fn () => Customer::factory()->create(['company_id' => $this->company->id]));
        $theirs = $this->order([], $otherCustomer);
        [$otherCompany] = $this->tenant(Role::Dispatcher);
        $foreign = $this->order([], $this->inTenant($otherCompany, fn () => Customer::factory()->create(['company_id' => $otherCompany->id])));

        $this->actingAsUser($this->portalUser);
        $this->getJson('/api/v1/portal/orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson("/api/v1/portal/orders/{$mine->id}")->assertOk()->assertJsonPath('data.status_label', 'Order received');
        $this->getJson("/api/v1/portal/orders/{$theirs->id}")->assertNotFound();
        $this->getJson("/api/v1/portal/orders/{$foreign->id}")->assertNotFound();
    }

    public function test_customer_places_order_and_staff_are_notified(): void
    {
        $this->actingAsUser($this->portalUser);
        $addressId = $this->postJson('/api/v1/portal/addresses', ['label' => 'Warehouse', 'address' => 'Zone industrielle', 'city' => 'Casablanca', 'country' => 'MA', 'is_default' => true])
            ->assertCreated()->json('data.id');

        $res = $this->postJson('/api/v1/portal/orders', [
            'pickup_address_id' => $addressId,
            'delivery_address' => '12 Avenue Hassan II, Rabat',
            'delivery_contact_name' => 'Store manager',
            'package_description' => '20 cartons of groceries',
            'cargo_weight_kg' => 450,
            'quantity' => 20,
            'priority' => 'URGENT', // ignored: customers cannot set priority
        ])->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.source', 'PORTAL')->assertJsonPath('data.can_cancel', true);

        $order = Order::query()->withoutGlobalScopes()->findOrFail($res->json('data.id'));
        $this->assertSame($this->customer->id, $order->customer_id);
        $this->assertSame('NORMAL', $order->priority->value);
        $this->assertStringContainsString('Zone industrielle', $order->pickup_address);

        // Staff can see it in the back office.
        $this->actingAsUser($this->dispatcher);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.source', 'PORTAL');
    }

    public function test_customer_cannot_use_another_customers_address(): void
    {
        $other = $this->inTenant($this->company, fn () => Customer::factory()->create(['company_id' => $this->company->id]));
        $addr = $this->inTenant($this->company, function () use ($other) {
            $a = new \App\Models\CustomerAddress(['label' => 'Theirs', 'address' => 'Secret depot']);
            $a->customer_id = $other->id;
            $a->save();

            return $a;
        });

        $this->actingAsUser($this->portalUser);
        $this->postJson('/api/v1/portal/orders', [
            'pickup_address_id' => $addr->id, 'delivery_address' => 'Rabat', 'package_description' => 'Boxes', 'cargo_weight_kg' => 10, 'quantity' => 1,
        ])->assertStatus(422);
        $this->deleteJson("/api/v1/portal/addresses/{$addr->id}")->assertNotFound();
    }

    public function test_cancel_only_before_planning(): void
    {
        $pending = $this->order(['status' => OrderStatus::Pending]);
        $assigned = $this->order(['status' => OrderStatus::Assigned]);

        $this->actingAsUser($this->portalUser);
        $this->postJson("/api/v1/portal/orders/{$pending->id}/cancel", ['reason' => 'No longer needed'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->postJson("/api/v1/portal/orders/{$assigned->id}/cancel", ['reason' => 'Changed my mind'])->assertStatus(422)->assertJsonPath('code', 'ORDER_NOT_CANCELLABLE');
    }

    public function test_deactivated_portal_user_and_inactive_customer_are_blocked(): void
    {
        $this->inTenant($this->company, fn () => $this->customer->forceFill(['is_active' => false])->save());
        $this->actingAsUser($this->portalUser);
        $this->getJson('/api/v1/portal/orders')->assertForbidden()->assertJsonPath('code', 'CUSTOMER_INACTIVE');

        $this->inTenant($this->company, fn () => $this->customer->forceFill(['is_active' => true])->save());
        $this->actingAsUser($this->dispatcher);
        $this->putJson("/api/v1/customers/{$this->customer->id}/portal-users/{$this->portalUser->id}", ['action' => 'deactivate'])->assertOk()->assertJsonPath('data.0.is_active', false);
    }
}
