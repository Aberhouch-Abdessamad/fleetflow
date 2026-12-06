<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Enums\DocumentStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fleet\DocumentUploadRequest;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Services\DocumentService;
use App\Support\Http\ListQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    private const RELATIONS = ['currentVersion.uploader:id,name', 'currentVersion.reviewer:id,name', 'versions.uploader:id,name', 'versions.reviewer:id,name'];

    public function __construct(private readonly DocumentService $documents)
    {
    }

    public function forVehicle(Vehicle $vehicle): AnonymousResourceCollection
    {
        $this->authorize('view', $vehicle);

        return DocumentResource::collection($vehicle->documents()->with(self::RELATIONS)->orderBy('type')->get());
    }

    public function forDriver(Driver $driver): AnonymousResourceCollection
    {
        $this->authorize('view', $driver);

        return DocumentResource::collection($driver->documents()->with(self::RELATIONS)->orderBy('type')->get());
    }

    public function uploadForVehicle(DocumentUploadRequest $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorize('manageDocuments', $vehicle);
        $version = $this->documents->upload($vehicle, $request->safe()->except('file'), $request->file('file'), $request->user());

        return (new DocumentResource($version->document->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function uploadForDriver(DocumentUploadRequest $request, Driver $driver): JsonResponse
    {
        $this->authorize('manageDocuments', $driver);
        $version = $this->documents->upload($driver, $request->safe()->except('file'), $request->file('file'), $request->user());

        return (new DocumentResource($version->document->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /** Company-wide document list (expiry monitoring). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $canVehicles = $user->hasPermissionTo(Permission::VehiclesView->value);
        $canDrivers = $user->hasPermissionTo(Permission::DriversView->value);
        abort_unless($canVehicles || $canDrivers, 403);

        $request->validate([
            'status' => ['nullable', Rule::enum(DocumentStatus::class)],
            'owner' => ['nullable', Rule::in(['vehicle', 'driver'])],
            'expiring_within' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $owners = array_filter([$canVehicles ? 'vehicle' : null, $canDrivers ? 'driver' : null]);
        if ($request->query('owner')) {
            $owners = array_intersect($owners, [$request->query('owner')]);
        }

        $query = Document::query()
            ->with(['documentable', 'currentVersion'])
            ->whereIn('documentable_type', $owners)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('expiring_within'), fn ($q, $d) => $q->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays((int) $d)));

        return DocumentResource::collection(ListQuery::paginate($query, $request, searchable: ['number', 'title'], sortable: ['expiry_date', 'type', 'status', 'updated_at'], defaultSort: 'expiry_date'));
    }

    public function verify(Request $request, DocumentVersion $version): DocumentResource
    {
        $this->authorizeManage($request, $version->document);

        return new DocumentResource($this->documents->verify($version, $request->user())->load(self::RELATIONS));
    }

    public function reject(ReasonRequest $request, DocumentVersion $version): DocumentResource
    {
        $this->authorizeManage($request, $version->document);

        return new DocumentResource($this->documents->reject($version, $request->user(), $request->validated('reason'))->load(self::RELATIONS));
    }

    public function file(Request $request, DocumentVersion $version): StreamedResponse
    {
        $owner = $version->document->documentable;
        $this->authorize('view', $owner);
        abort_unless(Storage::disk('local')->exists($version->file_path), 404);

        return Storage::disk('local')->response($version->file_path, $version->original_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeManage(Request $request, Document $document): void
    {
        $owner = $document->documentable;
        if (! $owner || ! $request->user()->can('manageDocuments', $owner)) {
            throw new AuthorizationException;
        }
    }
}
