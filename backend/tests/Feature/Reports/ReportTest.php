<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Enums\TripStatus;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Support\Export\XlsxWriter;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\OperationsSetup;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use OperationsSetup;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->setUpOperations();
        $this->accountant = $this->userWithRole(Role::Accountant, $this->company);
    }

    private function expense(float $amount, ExpenseStatus $status, ?int $companyId = null): void
    {
        $company = $companyId ? \App\Models\Company::query()->findOrFail($companyId) : $this->company;
        $this->inTenant($company, function () use ($amount, $status) {
            $e = new Expense([
                'expense_category_id' => ExpenseCategory::forCode('MAINTENANCE')->id, 'amount' => $amount, 'currency' => 'USD',
                'expense_date' => today()->toDateString(), 'description' => 'Test', 'vehicle_id' => null,
            ]);
            $e->forceFill(['reference' => 'EXP-T-'.uniqid(), 'status' => $status, 'submitted_by' => $this->dispatcher->id])->save();
        });
    }

    public function test_fleet_report_hides_costs_without_financial_permission(): void
    {
        $this->newTrip(['status' => TripStatus::Completed, 'vehicle_id' => $this->vehicle->id, 'driver_id' => $this->driver->id,
            'completed_at' => now(), 'actual_departure_at' => now()->subHours(3), 'departure_mileage' => 10000, 'arrival_mileage' => 10250]);

        $this->actingAsUser($this->dispatcher);
        $res = $this->getJson('/api/v1/reports/fleet')->assertOk()
            ->assertJsonPath('data.costs_hidden', true)
            ->assertJsonPath('data.rows.0.distance_km', 250)
            ->assertJsonPath('data.rows.0.trips', 1);
        $this->assertNotContains('money', array_column($res->json('data.columns'), 'type'));
        $this->assertArrayNotHasKey('total_cost', $res->json('data.rows.0'));

        $this->getJson('/api/v1/reports/financial')->assertForbidden();
        $this->get('/api/v1/reports/fleet/export?format=csv')->assertForbidden();
    }

    public function test_financial_report_counts_only_approved_and_paid_in_tenant(): void
    {
        $this->expense(100, ExpenseStatus::Approved);
        $this->expense(50, ExpenseStatus::Paid);
        $this->expense(999, ExpenseStatus::Pending);
        $this->expense(777, ExpenseStatus::Voided);
        [$other] = $this->tenant(Role::CompanyAdmin);
        $this->expense(5000, ExpenseStatus::Paid, $other->id);

        $this->actingAsUser($this->accountant);
        $this->getJson('/api/v1/reports/financial')->assertOk()
            ->assertJsonPath('data.summary.0.value', 150.0)
            ->assertJsonCount(2, 'data.rows');
    }

    public function test_csv_export(): void
    {
        $this->expense(42.5, ExpenseStatus::Approved);
        $this->actingAsUser($this->accountant);

        $res = $this->get('/api/v1/reports/financial/export?format=csv')->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Expense,Date,Category', $csv);
        $this->assertStringContainsString('42.5', $csv);
    }

    public function test_xlsx_export(): void
    {
        if (! XlsxWriter::available()) {
            $this->markTestSkipped('ext-zip not installed');
        }
        $this->actingAsUser($this->accountant);
        $res = $this->get('/api/v1/reports/fleet/export?format=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
    }

    public function test_unknown_report_and_range_limit(): void
    {
        $this->actingAsUser($this->accountant);
        $this->getJson('/api/v1/reports/secret')->assertNotFound();
        $this->getJson('/api/v1/reports/trips?from=2020-01-01&to='.today()->toDateString())->assertStatus(422);
    }

    public function test_dashboard_sections_follow_permissions(): void
    {
        $this->actingAsUser($this->dispatcher);
        $data = $this->getJson('/api/v1/dashboard/overview')->assertOk()->json('data');
        $this->assertArrayHasKey('trips', $data);
        $this->assertArrayNotHasKey('finance', $data);

        $this->actingAsUser($this->accountant);
        $data = $this->getJson('/api/v1/dashboard/overview')->assertOk()->json('data');
        $this->assertArrayHasKey('finance', $data);
        $this->assertArrayNotHasKey('orders', $data);
    }
}
