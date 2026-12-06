<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Enums\CompanyStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Notifications\CompanyStatusChangedNotification;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CompanyReviewTest extends TestCase
{
    private function pendingCompanyWithAdmin(): array
    {
        $company = Company::factory()->pending()->create();
        $admin = User::factory()->forCompany($company)->withRole(Role::CompanyAdmin)->create(['status' => UserStatus::Pending]);

        return [$company, $admin];
    }

    public function test_super_admin_approves_pending_company(): void
    {
        Notification::fake();
        [$company, $admin] = $this->pendingCompanyWithAdmin();
        $this->actingAsUser($this->superAdmin());

        $this->postJson("/api/v1/platform/companies/{$company->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'ACTIVE');

        $this->assertSame(UserStatus::Active, $admin->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'company.status_changed')->where('company_id', $company->id)->exists());
        Notification::assertSentTo($admin, CompanyStatusChangedNotification::class);

        // Default configuration provisioned for the tenant.
        app(TenantContext::class)->run($company->id, function () {
            $this->assertSame(1, CompanySetting::query()->count());
            $this->assertSame(8, VehicleCategory::query()->count());
        });
    }

    public function test_rejection_requires_reason_and_is_final(): void
    {
        Notification::fake();
        [$company] = $this->pendingCompanyWithAdmin();
        $this->actingAsUser($this->superAdmin());

        $this->postJson("/api/v1/platform/companies/{$company->id}/reject")->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->postJson("/api/v1/platform/companies/{$company->id}/reject", ['reason' => 'Registration documents are invalid.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'REJECTED');

        $this->postJson("/api/v1/platform/companies/{$company->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
    }

    public function test_suspension_blocks_company_users_and_reactivation_restores_access(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $admin = $this->userWithRole(Role::CompanyAdmin, $company);
        $super = $this->superAdmin();

        $this->actingAsUser($super);
        $this->postJson("/api/v1/platform/companies/{$company->id}/suspend", ['reason' => 'Unpaid subscription invoices.'])
            ->assertOk()->assertJsonPath('data.status', 'SUSPENDED');

        $this->actingAsUser($admin);
        $this->getJson('/api/v1/branches')->assertForbidden()->assertJsonPath('code', 'COMPANY_SUSPENDED');

        $this->actingAsUser($super);
        $this->postJson("/api/v1/platform/companies/{$company->id}/activate")->assertOk()->assertJsonPath('data.status', 'ACTIVE');

        $this->actingAsUser($admin);
        $this->getJson('/api/v1/branches')->assertOk();
    }

    public function test_company_admin_cannot_use_platform_endpoints(): void
    {
        [$company] = $this->pendingCompanyWithAdmin();
        $this->actingAsUser($this->userWithRole(Role::CompanyAdmin));

        $this->getJson('/api/v1/platform/companies')->assertForbidden();
        $this->postJson("/api/v1/platform/companies/{$company->id}/approve")->assertForbidden();
        $this->assertSame(CompanyStatus::Pending, $company->fresh()->status);
    }

    public function test_platform_lists_and_filters_companies(): void
    {
        Company::factory()->count(2)->create();
        Company::factory()->pending()->create(['name' => 'Zeta Pending Co']);
        $this->actingAsUser($this->superAdmin());

        $this->getJson('/api/v1/platform/companies?status=PENDING')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Zeta Pending Co');

        $this->getJson('/api/v1/platform/stats')->assertOk()->assertJsonPath('data.companies.total', 3);
    }
}
