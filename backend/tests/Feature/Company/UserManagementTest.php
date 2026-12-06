<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create();
        $this->admin = $this->userWithRole(Role::CompanyAdmin, $this->company);
    }

    public function test_admin_creates_user_and_invitation_is_sent(): void
    {
        Notification::fake();
        $this->actingAsUser($this->admin);

        $this->postJson('/api/v1/users', [
            'name' => 'Driver One',
            'email' => 'Driver.One@Example.test',
            'roles' => ['driver'],
        ])->assertCreated()
            ->assertJsonPath('data.email', 'driver.one@example.test')
            ->assertJsonPath('data.roles.0', 'driver')
            ->assertJsonPath('data.status', 'ACTIVE');

        $user = User::query()->where('email', 'driver.one@example.test')->firstOrFail();
        $this->assertSame($this->company->id, $user->company_id);
        Notification::assertSentTo($user, UserInvitationNotification::class);
    }

    public function test_platform_role_cannot_be_assigned_by_company(): void
    {
        $this->actingAsUser($this->admin);
        $target = $this->userWithRole(Role::Viewer, $this->company);

        $this->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@x.test', 'roles' => ['super_admin']])
            ->assertStatus(422)->assertJsonValidationErrors('roles.0');

        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => ['super_admin']])
            ->assertStatus(422);

        $this->assertFalse($target->fresh()->hasRole('super_admin'));
    }

    public function test_roles_without_permission_cannot_manage_users(): void
    {
        $viewer = $this->userWithRole(Role::Viewer, $this->company);
        $this->actingAsUser($viewer);

        $this->getJson('/api/v1/users')->assertOk();
        $this->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@x.test', 'roles' => ['viewer']])->assertForbidden();
        $this->postJson("/api/v1/users/{$this->admin->id}/deactivate")->assertForbidden();

        $driver = $this->userWithRole(Role::Driver, $this->company);
        $this->actingAsUser($driver);
        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_admin_cannot_deactivate_self_or_last_admin(): void
    {
        $this->actingAsUser($this->admin);

        $this->postJson("/api/v1/users/{$this->admin->id}/deactivate")
            ->assertStatus(422)->assertJsonPath('code', 'CANNOT_DEACTIVATE_SELF');

        $this->putJson("/api/v1/users/{$this->admin->id}/roles", ['roles' => ['viewer']])
            ->assertStatus(422)->assertJsonPath('code', 'CANNOT_DEMOTE_SELF');
    }

    public function test_deactivation_revokes_tokens_and_activation_restores(): void
    {
        $this->actingAsUser($this->admin);
        $user = $this->userWithRole(Role::Dispatcher, $this->company);
        $user->createToken('device');

        $this->postJson("/api/v1/users/{$user->id}/deactivate")->assertOk()->assertJsonPath('data.status', 'INACTIVE');
        $this->assertSame(0, $user->tokens()->count());

        $this->postJson("/api/v1/users/{$user->id}/activate")->assertOk()->assertJsonPath('data.status', 'ACTIVE');
    }

    public function test_direct_permissions_cannot_escalate_beyond_actor(): void
    {
        // Fleet manager given users.assign_roles but not expenses.approve.
        $manager = $this->userWithRole(Role::FleetManager, $this->company);
        $manager->givePermissionTo('users.assign_roles');
        $target = $this->userWithRole(Role::Viewer, $this->company);

        $this->actingAsUser($manager);

        $this->putJson("/api/v1/users/{$target->id}/permissions", ['permissions' => ['expenses.approve']])
            ->assertForbidden()->assertJsonPath('code', 'PERMISSION_ESCALATION');

        $this->putJson("/api/v1/users/{$target->id}/permissions", ['permissions' => ['vehicles.manage']])
            ->assertOk()->assertJsonPath('data.direct_permissions.0', 'vehicles.manage');

        $this->putJson("/api/v1/users/{$target->id}/permissions", ['permissions' => ['platform.companies.review']])
            ->assertStatus(422);
    }

    public function test_admin_can_send_password_reset(): void
    {
        Notification::fake();
        $this->actingAsUser($this->admin);
        $user = $this->userWithRole(Role::Accountant, $this->company);

        $this->postJson("/api/v1/users/{$user->id}/send-password-reset")->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_status_and_company_cannot_be_mass_assigned_on_update(): void
    {
        $this->actingAsUser($this->admin);
        $other = Company::factory()->create();
        $user = $this->userWithRole(Role::Viewer, $this->company);

        $this->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Renamed', 'company_id' => $other->id, 'status' => 'INACTIVE',
        ])->assertOk()->assertJsonPath('data.name', 'Renamed');

        $fresh = $user->fresh();
        $this->assertSame($this->company->id, $fresh->company_id);
        $this->assertTrue($fresh->isActive());
    }
}
