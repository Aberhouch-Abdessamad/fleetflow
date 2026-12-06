<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\UpdateCompanyProfileRequest;
use App\Http\Requests\Company\UploadLogoRequest;
use App\Http\Resources\CompanyResource;
use App\Services\CompanyProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyProfileController extends Controller
{
    public function __construct(private readonly CompanyProfileService $profiles)
    {
    }

    public function show(Request $request): CompanyResource
    {
        $company = $request->user()->company;
        $this->authorize('view', $company);

        return new CompanyResource($company);
    }

    public function update(UpdateCompanyProfileRequest $request): CompanyResource
    {
        $company = $request->user()->company;
        $this->authorize('update', $company);

        return new CompanyResource($this->profiles->update($company, $request->validated()));
    }

    public function uploadLogo(UploadLogoRequest $request): CompanyResource
    {
        $company = $request->user()->company;
        $this->authorize('update', $company);

        return new CompanyResource($this->profiles->storeLogo($company, $request->file('logo'), $request->user()));
    }

    /** Any member of the company may see its logo (used in the app shell). */
    public function logo(Request $request): StreamedResponse
    {
        $company = $request->user()->company;
        abort_unless($company->logo_path && Storage::disk('local')->exists($company->logo_path), 404);

        return Storage::disk('local')->response($company->logo_path, headers: [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
