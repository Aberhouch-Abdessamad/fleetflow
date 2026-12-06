<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\ReasonRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Services\CompanyReviewService;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformCompanyController extends Controller
{
    public function __construct(private readonly CompanyReviewService $review)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('platformViewAny', Company::class);

        $request->validate([
            'status' => ['nullable', Rule::enum(CompanyStatus::class)],
            'country' => ['nullable', 'string', 'size:2'],
        ]);

        $query = Company::query()
            ->withCount(['users', 'branches'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('country'), fn ($q, $c) => $q->where('country', strtoupper($c)));

        return CompanyResource::collection(ListQuery::paginate(
            $query,
            $request,
            searchable: ['name', 'legal_name', 'registration_number', 'email', 'city'],
            sortable: ['name', 'created_at', 'submitted_at', 'status'],
        ));
    }

    public function show(Company $company, AuditLogger $audit): CompanyResource
    {
        $this->authorize('platformView', $company);

        // Viewing tenant details from the platform is a sensitive action.
        $audit->log('platform.company_viewed', $company);

        return new CompanyResource($company->load('reviewer')->loadCount(['users', 'branches']));
    }

    public function approve(Request $request, Company $company): CompanyResource
    {
        $this->authorize('review', $company);

        return new CompanyResource($this->review->approve($company, $request->user()));
    }

    public function reject(ReasonRequest $request, Company $company): CompanyResource
    {
        $this->authorize('review', $company);

        return new CompanyResource($this->review->reject($company, $request->user(), $request->validated('reason')));
    }

    public function suspend(ReasonRequest $request, Company $company): CompanyResource
    {
        $this->authorize('suspend', $company);

        return new CompanyResource($this->review->suspend($company, $request->user(), $request->validated('reason')));
    }

    public function activate(Request $request, Company $company): CompanyResource
    {
        $this->authorize('suspend', $company);

        return new CompanyResource($this->review->reactivate($company, $request->user()));
    }

    public function logo(Company $company): StreamedResponse
    {
        $this->authorize('platformView', $company);
        abort_unless($company->logo_path && Storage::disk('local')->exists($company->logo_path), 404);

        return Storage::disk('local')->response($company->logo_path, headers: [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
