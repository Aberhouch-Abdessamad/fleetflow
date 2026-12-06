<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\DocumentType;
use App\Enums\NotificationEvent;
use App\Enums\Permission;
use App\Models\Company;
use App\Models\Document;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Services\DocumentService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Daily: recompute document statuses (VALID → EXPIRING_SOON → EXPIRED) and
 * send each configured expiry reminder once per expiry date.
 */
class MonitorDocuments extends Command
{
    protected $signature = 'fleetflow:monitor-documents';

    protected $description = 'Refresh document expiry statuses and send expiry reminders';

    public function handle(TenantContext $tenant, DocumentService $documents, NotificationDispatcher $notify): int
    {
        Company::query()->where('status', CompanyStatus::Active->value)->pluck('id')->each(function (int $companyId) use ($tenant, $documents, $notify) {
            $tenant->run($companyId, function () use ($companyId, $documents, $notify) {
                $reminderDays = $documents->reminderDays($companyId);
                rsort($reminderDays);

                Document::query()->whereNotNull('current_version_id')->with('documentable')->chunkById(200, function ($chunk) use ($documents, $notify, $reminderDays, $companyId) {
                    foreach ($chunk as $document) {
                        $documents->refresh($document);
                        $this->remind($document, $reminderDays, $notify, $companyId);
                    }
                });
            });
        });

        $this->info('Documents refreshed.');

        return self::SUCCESS;
    }

    /** @param  list<int>  $reminderDays  descending */
    private function remind(Document $document, array $reminderDays, NotificationDispatcher $notify, int $companyId): void
    {
        $days = $document->daysUntilExpiry();
        $owner = $document->documentable;

        if ($days === null || $owner === null) {
            return;
        }

        $key = $document->expiry_date->toDateString();
        $sent = $document->reminders_sent[$key] ?? [];

        // The tightest threshold reached that has not been sent yet (or "expired" once).
        $due = $days < 0 ? 0 : collect($reminderDays)->filter(fn ($d) => $days <= $d)->min();
        if ($due === null || in_array($due, $sent, true)) {
            return;
        }

        $isDriver = $owner instanceof Driver;
        $ownerName = $owner instanceof Vehicle ? $owner->registration_number : $owner->full_name;
        $when = $days < 0 ? 'has expired' : ($days === 0 ? 'expires today' : "expires in {$days} days");

        $notify->send(
            event: $document->type === DocumentType::DrivingLicense ? NotificationEvent::LicenseExpiring : NotificationEvent::DocumentExpiring,
            companyId: $companyId,
            title: "{$document->type->label()} {$when}",
            body: "{$document->type->label()} for {$ownerName} {$when} ({$key}). Upload the renewed document to avoid assignment blocks.",
            path: ($isDriver ? '/app/drivers/' : '/app/vehicles/').$owner->id.'?tab=documents',
            users: $isDriver && $owner->user ? [$owner->user] : null,
            permissions: [$isDriver ? Permission::DriverDocumentsManage->value : Permission::VehicleDocumentsManage->value],
            data: ['document_id' => $document->id, 'days' => $days],
            severity: $days < 0 ? 'danger' : 'warning',
        );

        $document->reminders_sent = [$key => [...$sent, $due]];
        $document->save();
    }
}
