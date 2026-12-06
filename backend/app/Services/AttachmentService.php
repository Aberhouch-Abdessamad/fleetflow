<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores private files on the non-public "local" disk under the owning
 * company's folder. Files are streamed only by AttachmentController after
 * authorising against the owning record.
 */
final class AttachmentService
{
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const DOCUMENT_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function store(Model $owner, UploadedFile $file, string $collection, ?User $uploader, array $metadata = []): Attachment
    {
        $companyId = (int) $owner->getAttribute('company_id');
        $path = $this->putFile($file, $companyId, $collection);

        $attachment = new Attachment([
            'collection' => $collection,
            'disk' => 'local',
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'metadata' => $metadata ?: null,
        ]);
        $attachment->company_id = $companyId;
        $attachment->uploaded_by = $uploader?->id;
        $attachment->attachable()->associate($owner);
        $attachment->save();

        return $attachment;
    }

    /** Store a base64 data-URL image (e.g. a captured signature). */
    public function storeDataUrl(Model $owner, string $dataUrl, string $collection, ?User $uploader): Attachment
    {
        if (! preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new BusinessRuleException('Invalid image data.', 'INVALID_IMAGE');
        }

        $binary = base64_decode($m[2], true);

        if ($binary === false || strlen($binary) > 1024 * 1024) {
            throw new BusinessRuleException('The image is invalid or larger than 1 MB.', 'INVALID_IMAGE');
        }

        $companyId = (int) $owner->getAttribute('company_id');
        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $path = "companies/{$companyId}/{$collection}/".Str::ulid().'.'.$ext;
        Storage::disk('local')->put($path, $binary);

        $attachment = new Attachment([
            'collection' => $collection, 'disk' => 'local', 'path' => $path,
            'original_name' => "{$collection}.{$ext}", 'mime_type' => "image/{$m[1]}", 'size' => strlen($binary),
        ]);
        $attachment->company_id = $companyId;
        $attachment->uploaded_by = $uploader?->id;
        $attachment->attachable()->associate($owner);
        $attachment->save();

        return $attachment;
    }

    public function putFile(UploadedFile $file, int $companyId, string $collection): string
    {
        $ext = $file->guessExtension() ?: 'bin';

        return $file->storeAs("companies/{$companyId}/{$collection}", Str::ulid().'.'.$ext, 'local');
    }

    public function delete(Attachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
    }
}
