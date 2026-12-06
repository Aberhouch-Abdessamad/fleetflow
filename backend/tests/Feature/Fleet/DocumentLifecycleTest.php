<?php

declare(strict_types=1);

namespace Tests\Feature\Fleet;

use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Models\Document;
use App\Models\Vehicle;
use App\Notifications\FleetNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentLifecycleTest extends TestCase
{
    public function test_renewal_keeps_previous_version_current_until_verified_and_reminders_are_sent_once(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$company, $manager] = $this->tenant(Role::FleetManager);
        $vehicle = $this->inTenant($company, fn () => Vehicle::factory()->create(['company_id' => $company->id]));
        $this->actingAsUser($manager);

        $upload = fn (string $expiry) => $this->post("/api/v1/vehicles/{$vehicle->id}/documents", [
            'type' => 'INSURANCE', 'expiry_date' => $expiry,
            'file' => UploadedFile::fake()->create('ins.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $v1 = $upload(now()->addDays(20)->toDateString())->json('data.pending_version.id');
        $this->postJson("/api/v1/document-versions/{$v1}/verify")->assertOk()->assertJsonPath('data.status', 'EXPIRING_SOON');

        // Renewal pending: v1 stays current.
        $doc = $upload(now()->addYear()->toDateString());
        $doc->assertJsonPath('data.current_version.version', 1)->assertJsonPath('data.pending_version.version', 2);

        // Daily monitor sends the 30-day reminder once.
        $this->artisan('fleetflow:monitor-documents')->assertSuccessful();
        $this->artisan('fleetflow:monitor-documents')->assertSuccessful();
        Notification::assertSentToTimes($manager, FleetNotification::class, 1);

        $this->postJson('/api/v1/document-versions/'.$doc->json('data.pending_version.id').'/verify')
            ->assertOk()->assertJsonPath('data.status', 'VALID')->assertJsonPath('data.current_version.version', 2);
    }

    public function test_status_moves_to_expired_after_expiry(): void
    {
        Storage::fake('local');
        [$company, $manager] = $this->tenant(Role::FleetManager);
        $vehicle = $this->inTenant($company, fn () => Vehicle::factory()->create(['company_id' => $company->id]));
        $this->actingAsUser($manager);

        $v = $this->post("/api/v1/vehicles/{$vehicle->id}/documents", [
            'type' => 'TECHNICAL_INSPECTION', 'expiry_date' => now()->addDays(2)->toDateString(),
            'file' => UploadedFile::fake()->create('ti.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('data.pending_version.id');
        $this->postJson("/api/v1/document-versions/{$v}/verify")->assertOk();

        $this->travel(5)->days();
        $this->artisan('fleetflow:monitor-documents')->assertSuccessful();

        $this->assertSame(DocumentStatus::Expired, $this->inTenant($company, fn () => Document::query()->firstOrFail()->status));
    }

    public function test_rejected_version_requires_reason(): void
    {
        Storage::fake('local');
        [$company, $manager] = $this->tenant(Role::FleetManager);
        $vehicle = $this->inTenant($company, fn () => Vehicle::factory()->create(['company_id' => $company->id]));
        $this->actingAsUser($manager);

        $v = $this->post("/api/v1/vehicles/{$vehicle->id}/documents", [
            'type' => 'TAX_DOCUMENT', 'file' => UploadedFile::fake()->create('tax.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->json('data.pending_version.id');

        $this->postJson("/api/v1/document-versions/{$v}/reject")->assertStatus(422);
        $this->postJson("/api/v1/document-versions/{$v}/reject", ['reason' => 'Blurry scan'])->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->postJson("/api/v1/document-versions/{$v}/verify")->assertStatus(422)->assertJsonPath('code', 'ALREADY_REVIEWED');
    }
}
