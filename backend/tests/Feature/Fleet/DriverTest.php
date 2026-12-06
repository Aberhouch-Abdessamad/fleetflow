<?php

declare(strict_types=1);

namespace Tests\Feature\Fleet;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Driver;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DriverTest extends TestCase
{
    private Company $company;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->company, $this->manager] = $this->tenant(Role::FleetManager);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Karim Driver',
            'phone' => '+212 600 111 222',
            'email' => 'karim@driver.test',
            'license_number' => 'ab123456',
            'license_categories' => ['B', 'C'],
            'license_expiry' => now()->addYears(2)->toDateString(),
        ], $overrides);
    }

    public function test_driver_is_created_pending_approval_with_optional_portal_invite(): void
    {
        Notification::fake();
        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/drivers', $this->payload(['account_mode' => 'invite']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'INACTIVE')
            ->assertJsonPath('data.is_approved', false)
            ->assertJsonPath('data.license_number', 'AB123456');

        $user = User::query()->where('email', 'karim@driver.test')->firstOrFail();
        $this->assertTrue($user->hasRole('driver'));
        Notification::assertSentTo($user, UserInvitationNotification::class);
    }

    public function test_expired_licence_and_unknown_category_are_rejected(): void
    {
        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/drivers', $this->payload(['license_expiry' => now()->subDay()->toDateString(), 'license_categories' => ['Z']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['license_expiry', 'license_categories.0']);
    }

    public function test_approval_requires_verified_mandatory_documents(): void
    {
        $this->actingAsUser($this->manager);
        $id = $this->postJson('/api/v1/drivers', $this->payload())->json('data.id');

        $this->postJson("/api/v1/drivers/{$id}/approve")->assertStatus(422)->assertJsonPath('code', 'DRIVER_NOT_READY');

        foreach (['DRIVING_LICENSE', 'IDENTITY_DOCUMENT'] as $type) {
            $versionId = $this->post("/api/v1/drivers/{$id}/documents", [
                'type' => $type,
                'expiry_date' => now()->addYears(2)->toDateString(),
                'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.pending_version.id');
            $this->postJson("/api/v1/document-versions/{$versionId}/verify")->assertOk();
        }

        $this->postJson("/api/v1/drivers/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'AVAILABLE');
    }

    public function test_suspension_requires_reason(): void
    {
        $driver = $this->inTenant($this->company, fn () => Driver::factory()->create(['company_id' => $this->company->id]));
        $this->actingAsUser($this->manager);

        $this->postJson("/api/v1/drivers/{$driver->id}/status", ['status' => 'SUSPENDED'])
            ->assertStatus(422)->assertJsonPath('code', 'REASON_REQUIRED');
        $this->postJson("/api/v1/drivers/{$driver->id}/status", ['status' => 'SUSPENDED', 'reason' => 'Speeding incident under review'])
            ->assertOk()->assertJsonPath('data.status', 'SUSPENDED');

        $this->assertContains('Driver is suspended', $this->getJson("/api/v1/drivers/{$driver->id}")->json('data.blockers'));
    }

    public function test_driver_can_view_own_profile_but_not_others(): void
    {
        $driverUser = $this->userWithRole(Role::Driver, $this->company);
        [$mine, $other] = $this->inTenant($this->company, fn () => [
            tap(Driver::factory()->create(['company_id' => $this->company->id]), fn ($d) => $d->forceFill(['user_id' => $driverUser->id])->save()),
            Driver::factory()->create(['company_id' => $this->company->id]),
        ]);

        $this->actingAsUser($driverUser);
        $this->getJson("/api/v1/drivers/{$mine->id}")->assertOk();
        $this->getJson("/api/v1/drivers/{$other->id}")->assertForbidden();
        $this->getJson('/api/v1/drivers')->assertForbidden();
    }

    public function test_documents_from_another_company_are_invisible(): void
    {
        $this->actingAsUser($this->manager);
        $id = $this->postJson('/api/v1/drivers', $this->payload())->json('data.id');
        $versionId = $this->post("/api/v1/drivers/{$id}/documents", [
            'type' => 'IDENTITY_DOCUMENT', 'expiry_date' => now()->addYear()->toDateString(),
            'file' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('data.pending_version.id');

        [, $outsider] = $this->tenant(Role::FleetManager);
        $this->actingAsUser($outsider);

        $this->getJson("/api/v1/document-versions/{$versionId}/file")->assertNotFound();
        $this->postJson("/api/v1/document-versions/{$versionId}/verify")->assertNotFound();
    }
}
