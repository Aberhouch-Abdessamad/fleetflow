<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\CompanyStatus;
use App\Enums\Permission;
use App\Enums\Role;
use PHPUnit\Framework\TestCase;

class RoleDefinitionsTest extends TestCase
{
    public function test_only_super_admin_holds_platform_permissions(): void
    {
        foreach (Role::cases() as $role) {
            $platform = array_filter($role->permissions(), fn (Permission $p) => $p->isPlatform());

            if ($role === Role::SuperAdmin) {
                $this->assertCount(count(Permission::platform()), $platform);
                $this->assertCount(count(Permission::platform()), $role->permissions(), 'Super admin must not hold tenant permissions.');
            } else {
                $this->assertSame([], $platform, "{$role->value} must not hold platform permissions.");
            }
        }
    }

    public function test_role_permission_lists_have_no_duplicates(): void
    {
        foreach (Role::cases() as $role) {
            $values = Permission::values($role->permissions());
            $this->assertSame(count($values), count(array_unique($values)), "Duplicate permission in {$role->value}");
        }
    }

    public function test_company_status_transitions(): void
    {
        $this->assertTrue(CompanyStatus::Pending->canTransitionTo(CompanyStatus::Active));
        $this->assertTrue(CompanyStatus::Pending->canTransitionTo(CompanyStatus::Rejected));
        $this->assertTrue(CompanyStatus::Active->canTransitionTo(CompanyStatus::Suspended));
        $this->assertTrue(CompanyStatus::Suspended->canTransitionTo(CompanyStatus::Active));
        $this->assertFalse(CompanyStatus::Rejected->canTransitionTo(CompanyStatus::Active));
        $this->assertFalse(CompanyStatus::Pending->canTransitionTo(CompanyStatus::Suspended));
        $this->assertFalse(CompanyStatus::Active->canTransitionTo(CompanyStatus::Pending));
    }
}
