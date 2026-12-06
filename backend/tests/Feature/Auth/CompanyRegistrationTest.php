<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CompanyRegisteredNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CompanyRegistrationTest extends TestCase
{
    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Atlas Freight',
            'legal_name' => 'Atlas Freight SARL',
            'registration_number' => 'RC-123456',
            'email' => 'contact@atlasfreight.test',
            'phone' => '+212 600 000 000',
            'country' => 'ma',
            'city' => 'Rabat',
            'address' => '10 Avenue Test',
            'contact_person_name' => 'Amina Test',
            'admin_name' => 'Amina Test',
            'admin_email' => 'amina@atlasfreight.test',
            'password' => 'Str0ngPassword!',
            'password_confirmation' => 'Str0ngPassword!',
            'accept_terms' => true,
        ], $overrides);
    }

    public function test_company_registers_as_pending_with_pending_admin(): void
    {
        Notification::fake();
        $superAdmin = $this->superAdmin();

        $this->postJson('/api/v1/auth/register-company', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.user.company.status', 'PENDING')
            ->assertJsonPath('data.user.roles.0', 'company_admin');

        $company = Company::query()->where('registration_number', 'RC-123456')->firstOrFail();
        $admin = User::query()->where('email', 'amina@atlasfreight.test')->firstOrFail();

        $this->assertSame(CompanyStatus::Pending, $company->status);
        $this->assertSame('MA', $company->country);
        $this->assertSame(UserStatus::Pending, $admin->status);
        $this->assertSame($company->id, $admin->company_id);

        // No e-mail verification: every Super Admin is notified straight away so
        // the registration can be reviewed and approved.
        Notification::assertSentTo($superAdmin, CompanyRegisteredNotification::class);
    }

    public function test_duplicate_registration_number_and_emails_are_rejected(): void
    {
        Company::factory()->create(['registration_number' => 'RC-123456', 'email' => 'contact@atlasfreight.test']);

        $this->postJson('/api/v1/auth/register-company', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['registration_number', 'email']);
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register-company', $this->payload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_status_fields_cannot_be_injected_at_registration(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register-company', $this->payload(['status' => 'ACTIVE']))
            ->assertCreated();

        $company = Company::query()->where('registration_number', 'RC-123456')->firstOrFail();
        $this->assertSame(CompanyStatus::Pending, $company->status);
    }

    public function test_pending_company_user_cannot_reach_tenant_endpoints(): void
    {
        $company = Company::factory()->pending()->create();
        $user = User::factory()->forCompany($company)->create(['status' => UserStatus::Pending]);
        $this->actingAsUser($user);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.company.status', 'PENDING');
        $this->getJson('/api/v1/branches')->assertForbidden()->assertJsonPath('code', 'COMPANY_PENDING');
    }
}
