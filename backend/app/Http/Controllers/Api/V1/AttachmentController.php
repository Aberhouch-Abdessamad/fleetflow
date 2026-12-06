<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams private files. Access follows the owning record: whoever may view
 * the vehicle / trip / expense may view its files. Tenant scoping on the
 * binding already hides other companies' attachments.
 */
class AttachmentController extends Controller
{
    /** Collections whose files are part of an immutable record and cannot be removed. */
    private const LOCKED = ['delivery_evidence', 'signature', 'receipt', 'invoice', 'inspection_photo', 'incident_photo'];

    public function show(Attachment $attachment): StreamedResponse
    {
        $owner = $attachment->attachable;
        abort_if($owner === null, 404);
        $this->authorize('view', $owner);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Attachment $attachment, AttachmentService $files): Response
    {
        $owner = $attachment->attachable;
        abort_if($owner === null, 404);
        $this->authorize('update', $owner);

        if (in_array($attachment->collection, self::LOCKED, true)) {
            throw new BusinessRuleException('This file is part of an operational or financial record and cannot be removed.', 'ATTACHMENT_LOCKED');
        }

        $files->delete($attachment);

        return response()->noContent();
    }
}
