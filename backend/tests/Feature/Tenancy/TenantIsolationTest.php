<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Enums\Role;
use App\Exceptions\TenantViolationException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    private Company $companyA;

    private Company $companyB;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->companyA = Company::factory()->create();
        $this->companyB = Company::factory()->create();
        $this->adminA = $this->userWithRole(Role::CompanyAdmin, $this->companyA);
    }

    public function test_lists_only_contain_own_company_records(): void
    {
        Branch::factory()->count(2)->create(['company_id' => $this->companyA->id]);
        Branch::factory()->count(3)->create(['company_id' => $this->companyB->id]);
        User::factory()->count(4)->forCompany($this->companyB)->create();

        $this->actingAsUser($this->adminA);

        $this->getJson('/api/v1/branches')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/users')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_other_company_records_resolve_to_not_found(): void
    {
        $branchB = Branch::factory()->create(['company_id' => $this->companyB->id]);
        $userB = User::factory()->forCompany($this->companyB)->create();

        $this->actingAsUser($this->adminA);

        $this->getJson("/api/v1/branches/{$branchB->id}")->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->putJson("/api/v1/branches/{$branchB->id}", ['name' => 'Hijacked'])->assertNotFound();
        $this->deleteJson("/api/v1/branches/{$branchB->id}")->assertNotFound();
        $this->getJson("/api/v1/users/{$userB->id}")->assertNotFound();
        $this->postJson("/api/v1/users/{$userB->id}/deactivate")->assertNotFound();
        $this->putJson("/api/v1/users/{$userB->id}/roles", ['roles' => ['viewer']])->assertNotFound();

        $this->assertNotSame('Hijacked', $branchB->fresh()->name);
        $this->assertTrue($userB->fresh()->isActive());
    }

    public function test_cross_company_relationship_manipulation_fails(): void
    {
        $branchB = Branch::factory()->create(['company_id' => $this->companyB->id]);
        $departmentB = Department::factory()->create(['company_id' => $this->companyB->id]);
        $userB = User::factory()->forCompany($this->companyB)->create();

        $this->actingAsUser($this->adminA);

        $this->postJson('/api/v1/users', [
            'name' => 'New Hire',
            'email' => 'hire@a.test',
            'roles' => ['viewer'],
            'branch_id' => $branchB->id,
            'department_id' => $departmentB->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['branch_id', 'department_id']);

        $this->postJson('/api/v1/branches', [
            'name' => 'Depot', 'code' => 'DEP', 'manager_user_id' => $userB->id,
        ])->assertStatus(422)->assertJsonValidationErrors('manager_user_id');

        $this->postJson('/api/v1/departments', [
            'name' => 'Ops', 'code' => 'OPS', 'branch_id' => $branchB->id,
        ])->assertStatus(422)->assertJsonValidationErrors('branch_id');
    }

    public function test_company_id_cannot_be_injected_on_create(): void
    {
        $this->actingAsUser($this->adminA);

        $this->postJson('/api/v1/branches', [
            'name' => 'Injected', 'code' => 'INJ', 'company_id' => $this->companyB->id,
        ])->assertCreated();

        $this->assertDatabaseHas('branches', ['code' => 'INJ', 'company_id' => $this->companyA->id]);
        $this->assertDatabaseMissing('branches', ['code' => 'INJ', 'company_id' => $this->companyB->id]);
    }

    public function test_branch_codes_are_unique_per_company_only(): void
    {
        Branch::factory()->create(['company_id' => $this->companyB->id, 'code' => 'CAS']);
        $this->actingAsUser($this->adminA);

        $this->postJson('/api/v1/branches', ['name' => 'Casablanca', 'code' => 'cas'])->assertCreated();
        $this->postJson('/api/v1/branches', ['name' => 'Casablanca 2', 'code' => 'CAS'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_audit_logs_are_isolated(): void
    {
        $adminB = $this->userWithRole(Role::CompanyAdmin, $this->companyB);

        $this->actingAsUser($adminB);
        $this->postJson('/api/v1/branches', ['name' => 'B Branch', 'code' => 'BBB'])->assertCreated();

        $this->actingAsUser($this->adminA);
        $this->getJson('/api/v1/audit-logs')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_writing_into_another_tenant_throws(): void
    {
        $this->expectException(TenantViolationException::class);

        app(TenantContext::class)->run($this->companyA->id, function () {
            $branch = new Branch(['name' => 'X', 'code' => 'X']);
            $branch->company_id = $this->companyB->id;
            $branch->save();
        });
    }

    public function test_enforced_context_without_company_fails_closed(): void
    {
        Branch::factory()->create(['company_id' => $this->companyA->id]);

        $context = app(TenantContext::class);
        $context->enforce();

        try {
            $this->assertSame(0, Branch::query()->count());
        } finally {
            $context->clear();
        }
    }

    public function test_super_admin_has_no_implicit_tenant_access(): void
    {
        $this->actingAsUser($this->superAdmin());

        $this->getJson('/api/v1/branches')->assertForbidden()->assertJsonPath('code', 'COMPANY_REQUIRED');
        $this->getJson('/api/v1/users')->assertForbidden();
    }
}
