<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Tests\TestCase;

class LoginTest extends TestCase
{
    public function test_user_can_sign_in_and_receives_token_and_permissions(): void
    {
        $user = $this->userWithRole(Role::Dispatcher);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => strtoupper($user->email),
            'password' => 'Password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.roles.0', 'dispatcher');

        $this->assertContains('trips.assign', $response->json('data.user.permissions'));
        $this->assertNotContains('users.create', $response->json('data.user.permissions'));
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_invalid_credentials_are_rejected_and_audited(): void
    {
        $user = $this->userWithRole(Role::Viewer);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrors('email');

        $this->assertTrue(AuditLog::query()->where('action', 'auth.login_failed')->exists());
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $user = User::factory()->inactive()->withRole(Role::Viewer)->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123'])
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = $this->userWithRole(Role::Viewer);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    public function test_deactivated_user_with_existing_token_is_blocked(): void
    {
        $user = $this->userWithRole(Role::Viewer);
        $token = $user->createToken('test')->plainTextToken;
        $user->forceFill(['status' => 'INACTIVE'])->save();

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }
}
