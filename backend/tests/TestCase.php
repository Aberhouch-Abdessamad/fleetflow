<?php

declare(strict_types=1);

namespace Tests;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    protected function userWithRole(Role $role, ?Company $company = null): User
    {
        $company ??= Company::factory()->create();

        return User::factory()->forCompany($company)->withRole($role)->create();
    }

    /**
     * An active company with default settings, the given role, and a tenant
     * context so factories can create tenant records directly.
     *
     * @return array{0: Company, 1: User}
     */
    protected function tenant(Role $role = Role::CompanyAdmin): array
    {
        $company = Company::factory()->create();
        app(\App\Services\CompanyProvisioningService::class)->provision($company);
        $user = $this->userWithRole($role, $company);

        return [$company, $user];
    }

    /** Run a callback inside a company's tenant context (factories, assertions). */
    protected function inTenant(Company $company, \Closure $callback): mixed
    {
        return app(\App\Support\Tenancy\TenantContext::class)->run($company->id, $callback);
    }

    protected function superAdmin(): User
    {
        return User::factory()->superAdmin()->create();
    }

    protected function actingAsUser(User $user): User
    {
        Sanctum::actingAs($user);

        return $user;
    }
}
