<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CompanyStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use App\Services\CompanyProvisioningService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Optional local demo tenant (run with: php artisan db:seed --class=DemoCompanySeeder).
 * Never run automatically in production. All accounts use the password "Password123".
 */
class DemoCompanySeeder extends Seeder
{
    public function run(CompanyProvisioningService $provisioning, TenantContext $tenant): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoCompanySeeder is disabled in production.');

            return;
        }

        if (Company::query()->where('slug', 'atlas-logistics')->exists()) {
            $this->command?->info('Demo company already exists — skipped.');

            return;
        }

        $company = new Company([
            'name' => 'Atlas Logistics',
            'legal_name' => 'Atlas Logistics SARL',
            'registration_number' => 'DEMO-0001',
            'email' => 'contact@atlas-logistics.test',
            'phone' => '+212 522 000 000',
            'country' => 'MA',
            'city' => 'Casablanca',
            'address' => '1 Boulevard Demo',
            'contact_person_name' => 'Demo Admin',
        ]);
        $company->slug = 'atlas-logistics';
        $company->status = CompanyStatus::Active;
        $company->submitted_at = now();
        $company->approved_at = now();
        $company->save();

        $provisioning->provision($company);

        $tenant->run($company->id, function () use ($company) {
            $hq = Branch::query()->create([
                'name' => 'Casablanca HQ', 'code' => 'CAS', 'city' => 'Casablanca', 'country' => 'MA', 'is_headquarters' => true,
            ]);
            Branch::query()->create(['name' => 'Tangier Depot', 'code' => 'TNG', 'city' => 'Tangier', 'country' => 'MA']);
            $ops = Department::query()->create(['name' => 'Operations', 'code' => 'OPS', 'branch_id' => $hq->id]);
            Department::query()->create(['name' => 'Finance', 'code' => 'FIN', 'branch_id' => $hq->id]);

            $accounts = [
                ['Demo Admin', 'admin@atlas-logistics.test', Role::CompanyAdmin],
                ['Fatima Fleet', 'fleet@atlas-logistics.test', Role::FleetManager],
                ['Youssef Dispatch', 'dispatch@atlas-logistics.test', Role::Dispatcher],
                ['Karim Driver', 'driver@atlas-logistics.test', Role::Driver],
                ['Salma Maintenance', 'maintenance@atlas-logistics.test', Role::MaintenanceManager],
                ['Omar Accounts', 'accounts@atlas-logistics.test', Role::Accountant],
                ['Nadia Viewer', 'viewer@atlas-logistics.test', Role::Viewer],
            ];

            foreach ($accounts as [$name, $email, $role]) {
                $user = new User([
                    'name' => $name, 'email' => $email, 'password' => 'Password123',
                    'branch_id' => $hq->id, 'department_id' => $ops->id, 'job_title' => $role->label(),
                ]);
                $user->company_id = $company->id;
                $user->status = UserStatus::Active;
                $user->save();
                $user->assignRole($role->value);
            }
        });

        $this->command?->info('Demo company "Atlas Logistics" created (password: Password123).');
    }
}
