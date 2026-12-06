<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\DocumentVersionStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CompanySetting;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Versioned vehicle/driver documents:
 * upload → PENDING_VERIFICATION → verify (VALID / EXPIRING_SOON / EXPIRED) or reject.
 * Renewal = uploading a new version; the previous verified version stays
 * current until the new one is verified.
 */
final class DocumentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttachmentService $files,
    ) {
    }

    /**
     * @param  array{type: string, title?: ?string, number?: ?string, issue_date?: ?string, expiry_date?: ?string, document_id?: ?int}  $data
     */
    public function upload(Vehicle|Driver $owner, array $data, UploadedFile $file, User $by): DocumentVersion
    {
        $type = DocumentType::from($data['type']);
        $this->assertTypeAllowed($owner, $type);

        return DB::transaction(function () use ($owner, $data, $file, $by, $type) {
            $document = isset($data['document_id'])
                ? $owner->documents()->whereKey($data['document_id'])->lockForUpdate()->firstOrFail()
                : ($type->isSingleton() ? $owner->documents()->where('type', $type->value)->lockForUpdate()->first() : null);

            if ($document === null) {
                $document = new Document(['type' => $type->value, 'title' => $data['title'] ?? null]);
                $document->company_id = $owner->company_id;
                $document->status = DocumentStatus::PendingVerification;
                $document->documentable()->associate($owner);
                $document->save();
            }

            $version = new DocumentVersion([
                'document_id' => $document->id,
                'version' => (int) $document->versions()->max('version') + 1,
                'number' => $data['number'] ?? null,
                'issue_date' => $data['issue_date'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'file_path' => $this->files->putFile($file, $owner->company_id, 'documents'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
                'mime_type' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
            $version->company_id = $owner->company_id;
            $version->status = DocumentVersionStatus::PendingVerification;
            $version->uploaded_by = $by->id;
            $version->save();

            $this->refresh($document);
            $this->audit->log('document.uploaded', $document, new: [
                'type' => $type->value, 'version' => $version->version, 'expiry_date' => $version->expiry_date?->toDateString(),
            ], metadata: ['owner' => $owner->getMorphClass(), 'owner_id' => $owner->id]);

            return $version;
        });
    }

    public function verify(DocumentVersion $version, User $by): Document
    {
        return DB::transaction(function () use ($version, $by) {
            $version = DocumentVersion::query()->lockForUpdate()->findOrFail($version->id);
            $this->assertPending($version);

            $document = $version->document()->lockForUpdate()->firstOrFail();

            if ($document->type->requiresExpiry() && $version->expiry_date === null) {
                throw new BusinessRuleException('This document type needs an expiry date before it can be verified.', 'EXPIRY_REQUIRED');
            }

            $version->status = DocumentVersionStatus::Verified;
            $version->reviewed_by = $by->id;
            $version->reviewed_at = now();
            $version->save();

            // A newer verified version becomes current; never roll back to an older one.
            $current = $document->currentVersion;
            if ($current === null || $version->version > $current->version) {
                $document->current_version_id = $version->id;
                $document->number = $version->number;
                $document->issue_date = $version->issue_date;
                $document->expiry_date = $version->expiry_date;
                $document->reminders_sent = null;
            }
            $document->save();
            $this->refresh($document);

            // Keep the driver's licence expiry in sync with the verified licence.
            if ($document->type === DocumentType::DrivingLicense && $document->documentable instanceof Driver && $document->expiry_date) {
                $document->documentable->forceFill(['license_expiry' => $document->expiry_date])->save();
            }

            $this->audit->log('document.verified', $document, new: ['version' => $version->version, 'status' => $document->status->value], actor: $by);

            return $document;
        });
    }

    public function reject(DocumentVersion $version, User $by, string $reason): Document
    {
        return DB::transaction(function () use ($version, $by, $reason) {
            $version = DocumentVersion::query()->lockForUpdate()->findOrFail($version->id);
            $this->assertPending($version);

            $version->status = DocumentVersionStatus::Rejected;
            $version->reviewed_by = $by->id;
            $version->reviewed_at = now();
            $version->rejection_reason = $reason;
            $version->save();

            $document = $version->document;
            $this->refresh($document);
            $this->audit->log('document.rejected', $document, new: ['version' => $version->version], metadata: ['reason' => $reason], actor: $by);

            return $document;
        });
    }

    /** Recompute the stored status from the current verified version and the expiry window. */
    public function refresh(Document $document): Document
    {
        $document->status = $this->computeStatus($document);
        $document->save();

        return $document;
    }

    public function computeStatus(Document $document): DocumentStatus
    {
        if ($document->current_version_id === null) {
            $latest = $document->versions()->first();

            return $latest?->status === DocumentVersionStatus::Rejected ? DocumentStatus::Rejected : DocumentStatus::PendingVerification;
        }

        $days = $document->daysUntilExpiry();

        if ($days === null) {
            return DocumentStatus::Valid;
        }

        if ($days < 0) {
            return DocumentStatus::Expired;
        }

        $window = max($this->reminderDays($document->company_id) ?: [30]);

        return $days <= $window ? DocumentStatus::ExpiringSoon : DocumentStatus::Valid;
    }

    /**
     * Mandatory documents that are missing or unusable for an owner.
     *
     * @return list<string> Human-readable problems.
     */
    public function mandatoryProblems(Vehicle|Driver $owner): array
    {
        $types = $owner instanceof Vehicle ? DocumentType::vehicleTypes() : DocumentType::driverTypes();
        $docs = $owner->documents()->get()->keyBy(fn (Document $d) => $d->type->value);
        $problems = [];

        foreach ($types as $type) {
            if (! $type->isMandatory()) {
                continue;
            }
            $doc = $docs->get($type->value);
            if ($doc === null) {
                $problems[] = "{$type->label()} is missing";
            } elseif (! $this->computeStatus($doc)->isUsable()) {
                $problems[] = "{$type->label()} is ".strtolower(str_replace('_', ' ', $this->computeStatus($doc)->value));
            }
        }

        return $problems;
    }

    /** @return list<int> */
    public function reminderDays(int $companyId): array
    {
        $days = CompanySetting::query()->withoutGlobalScopes()->where('company_id', $companyId)->value('document_reminder_days');
        $days = is_string($days) ? json_decode($days, true) : $days;

        return array_map('intval', $days ?: config('fleetflow.company_defaults.document_reminder_days'));
    }

    private function assertTypeAllowed(Model $owner, DocumentType $type): void
    {
        $allowed = $owner instanceof Vehicle ? $type->forVehicles() : $type->forDrivers();

        if (! $allowed) {
            throw new BusinessRuleException("{$type->label()} cannot be attached here.", 'INVALID_DOCUMENT_TYPE', ['type' => ['Invalid document type.']]);
        }
    }

    private function assertPending(DocumentVersion $version): void
    {
        if ($version->status !== DocumentVersionStatus::PendingVerification) {
            throw new BusinessRuleException('This version has already been reviewed.', 'ALREADY_REVIEWED');
        }
    }
}
