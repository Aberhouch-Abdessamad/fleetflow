<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyProvisioningService;
use Tests\TestCase;

class CompanyConfigurationTest extends TestCase
{
    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create();
        app(CompanyProvisioningService::class)->provision($this->company);
        $this->admin = $this->userWithRole(Role::CompanyAdmin, $this->company);
    }

    public function test_settings_partial_update_merges_nested_values(): void
    {
        $this->actingAsUser($this->admin);

        $this->putJson('/api/v1/company/settings', [
            'timezone' => 'Africa/Casablanca',
            'currency' => 'MAD',
            'working_hours' => ['saturday' => ['enabled' => true, 'start' => '09:00', 'end' => '13:00']],
        ])->assertOk()
            ->assertJsonPath('data.timezone', 'Africa/Casablanca')
            ->assertJsonPath('data.currency', 'MAD')
            ->assertJsonPath('data.working_hours.saturday.enabled', true)
            ->assertJsonPath('data.working_hours.monday.enabled', true);
    }

    public function test_settings_validation(): void
    {
        $this->actingAsUser($this->admin);

        $this->putJson('/api/v1/company/settings', [
            'timezone' => 'Mars/Olympus',
            'currency' => 'mad',
            'fuel_types' => ['UNOBTAINIUM'],
            'working_hours' => ['monday' => ['enabled' => true, 'start' => '18:00', 'end' => '08:00']],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'timezone', 'currency', 'fuel_types.0', 'working_hours.monday.end',
        ]);
    }

    public function test_viewer_cannot_update_settings_or_profile(): void
    {
        $this->actingAsUser($this->userWithRole(Role::Viewer, $this->company));

        $this->getJson('/api/v1/company/settings')->assertOk();
        $this->putJson('/api/v1/company/settings', ['currency' => 'EUR'])->assertForbidden();
        $this->putJson('/api/v1/company', ['name' => 'Nope'])->assertForbidden();
    }

    public function test_only_one_headquarters_per_company(): void
    {
        $this->actingAsUser($this->admin);

        $first = $this->postJson('/api/v1/branches', ['name' => 'HQ 1', 'code' => 'HQ1', 'is_headquarters' => true])->json('data.id');
        $this->postJson('/api/v1/branches', ['name' => 'HQ 2', 'code' => 'HQ2', 'is_headquarters' => true])->assertCreated();

        $this->assertFalse(Branch::query()->withoutGlobalScopes()->findOrFail($first)->is_headquarters);
    }

    public function test_branch_with_users_cannot_be_deleted(): void
    {
        $this->actingAsUser($this->admin);
        $branch = Branch::factory()->create(['company_id' => $this->company->id]);
        User::factory()->forCompany($this->company)->create(['branch_id' => $branch->id]);

        $this->deleteJson("/api/v1/branches/{$branch->id}")
            ->assertStatus(422)->assertJsonPath('code', 'BRANCH_IN_USE');
    }

    public function test_company_admin_cannot_change_legal_identifiers(): void
    {
        $this->actingAsUser($this->admin);
        $original = $this->company->registration_number;

        $this->putJson('/api/v1/company', ['name' => 'New Name', 'registration_number' => 'HACK', 'status' => 'ACTIVE'])
            ->assertOk()->assertJsonPath('data.name', 'New Name');

        $this->assertSame($original, $this->company->fresh()->registration_number);
    }

    public function test_dashboard_overview_reflects_real_data(): void
    {
        $this->actingAsUser($this->admin);
        Branch::factory()->count(2)->create(['company_id' => $this->company->id]);

        $this->getJson('/api/v1/dashboard/overview')
            ->assertOk()
            ->assertJsonPath('data.branches.total', 2)
            ->assertJsonPath('data.users.total', 1)
            ->assertJsonPath('data.vehicle_categories', 8);
    }
}
