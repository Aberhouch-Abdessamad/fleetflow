<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    private Company $company;

    private User $manager;

    private User $accountant;

    private User $otherAccountant;

    private int $tolls;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        [$this->company, $this->manager] = $this->tenant(Role::FleetManager);
        $this->accountant = $this->userWithRole(Role::Accountant, $this->company);
        $this->otherAccountant = $this->userWithRole(Role::Accountant, $this->company);
        $this->tolls = $this->inTenant($this->company, fn () => ExpenseCategory::query()->where('name', 'Tolls')->firstOrFail()->id);
    }

    private function submit(array $overrides = []): int
    {
        $this->actingAsUser($this->manager);

        return $this->postJson('/api/v1/expenses', [
            'expense_category_id' => $this->tolls, 'amount' => 25.5, 'expense_date' => today()->toDateString(),
            'description' => 'Highway toll A1', ...$overrides,
        ])->assertCreated()->assertJsonPath('data.status', 'PENDING')->json('data.id');
    }

    public function test_full_lifecycle_with_history(): void
    {
        $id = $this->submit();

        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/expenses/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->postJson("/api/v1/expenses/{$id}/pay", ['payment_reference' => 'TRX-1', 'payment_method' => 'BANK_TRANSFER'])
            ->assertOk()->assertJsonPath('data.status', 'PAID')->assertJsonPath('data.payment_reference', 'TRX-1');

        $history = $this->getJson("/api/v1/expenses/{$id}")->assertOk()->json('data.history');
        $this->assertSame(['PENDING', 'APPROVED', 'PAID'], array_column($history, 'to'));
    }

    public function test_reference_format(): void
    {
        $id = $this->submit();
        $this->assertMatchesRegularExpression('/^EXP-\d{4}-\d{6}$/', Expense::query()->withoutGlobalScopes()->findOrFail($id)->reference);
    }

    public function test_self_approval_is_refused(): void
    {
        $this->actingAsUser($this->accountant);
        // Accountants cannot submit at all; give the admin both rights instead.
        $admin = $this->userWithRole(Role::CompanyAdmin, $this->company);
        $this->actingAsUser($admin);
        $id = $this->postJson('/api/v1/expenses', [
            'expense_category_id' => $this->tolls, 'amount' => 10, 'expense_date' => today()->toDateString(), 'description' => 'Parking',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/expenses/{$id}/approve")->assertStatus(422)->assertJsonPath('code', 'SELF_APPROVAL');
    }

    public function test_approved_expenses_are_immutable_and_corrected_by_replacement(): void
    {
        $id = $this->submit();
        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/expenses/{$id}/approve")->assertOk();

        $this->actingAsUser($this->manager);
        $this->putJson("/api/v1/expenses/{$id}", ['amount' => 99])->assertForbidden();

        $this->actingAsUser($this->accountant);
        $newId = $this->postJson("/api/v1/expenses/{$id}/correct", ['amount' => 52, 'reason' => 'Typo in amount'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.amount', 52.0)
            ->assertJsonPath('data.correction_of.id', $id)
            ->json('data.id');

        $original = Expense::query()->withoutGlobalScopes()->findOrFail($id);
        $this->assertSame('VOIDED', $original->status->value);
        $this->assertSame('25.50', $original->amount);
        $this->assertNotSame($id, $newId);

        // The corrector submitted the replacement, so another accountant approves it.
        $this->postJson("/api/v1/expenses/{$newId}/approve")->assertStatus(422)->assertJsonPath('code', 'SELF_APPROVAL');
        $this->actingAsUser($this->otherAccountant);
        $this->postJson("/api/v1/expenses/{$newId}/approve")->assertOk();
    }

    public function test_pending_expense_can_be_edited_by_submitter_only(): void
    {
        $id = $this->submit();
        $this->putJson("/api/v1/expenses/{$id}", ['amount' => 30])->assertOk()->assertJsonPath('data.amount', 30.0);

        $this->actingAsUser($this->accountant);
        $this->putJson("/api/v1/expenses/{$id}", ['amount' => 31])->assertForbidden();
    }

    public function test_invalid_transitions_are_refused(): void
    {
        $id = $this->submit();
        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/expenses/{$id}/pay")->assertStatus(422)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->postJson("/api/v1/expenses/{$id}/reject", ['reason' => 'No receipt'])->assertOk();
        $this->postJson("/api/v1/expenses/{$id}/approve")->assertStatus(422)->assertJsonPath('code', 'INVALID_TRANSITION');
    }

    public function test_submitter_can_withdraw_pending(): void
    {
        $id = $this->submit();
        $this->postJson("/api/v1/expenses/{$id}/void", ['reason' => 'Duplicate'])->assertOk()->assertJsonPath('data.status', 'VOIDED');
    }

    public function test_summary_excludes_voided_and_rejected(): void
    {
        $a = $this->submit(['amount' => 100]);
        $b = $this->submit(['amount' => 40]);
        $this->submit(['amount' => 7]);
        $this->actingAsUser($this->accountant);
        $this->postJson("/api/v1/expenses/{$a}/approve")->assertOk();
        $this->postJson("/api/v1/expenses/{$b}/reject", ['reason' => 'Not company business'])->assertOk();

        $this->getJson('/api/v1/expenses/summary')->assertOk()
            ->assertJsonPath('data.spend', 100.0)
            ->assertJsonPath('data.awaiting_approval', 1)
            ->assertJsonPath('data.awaiting_payment', 1);
    }

    public function test_system_categories_stay_active(): void
    {
        $fuel = $this->inTenant($this->company, fn () => ExpenseCategory::forCode('FUEL')->id);
        $this->actingAsUser($this->accountant);
        $this->putJson("/api/v1/expense-categories/{$fuel}", ['is_active' => false])->assertStatus(422);
        $this->postJson('/api/v1/expense-categories', ['name' => 'Tolls'])->assertStatus(422);
        $this->postJson('/api/v1/expense-categories', ['name' => 'Road tax'])->assertCreated();
    }

    public function test_tenant_isolation(): void
    {
        $id = $this->submit();
        [, $outsider] = $this->tenant(Role::Accountant);
        $this->actingAsUser($outsider);
        $this->getJson("/api/v1/expenses/{$id}")->assertNotFound();
        $this->postJson("/api/v1/expenses/{$id}/approve")->assertNotFound();
        $this->postJson('/api/v1/expenses', [
            'expense_category_id' => $this->tolls, 'amount' => 1, 'expense_date' => today()->toDateString(), 'description' => 'xxx',
        ])->assertForbidden();
    }
}
