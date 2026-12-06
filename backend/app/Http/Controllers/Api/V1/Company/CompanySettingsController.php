<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Company;

use App\Enums\NotificationEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\UpdateCompanySettingsRequest;
use App\Http\Resources\CompanySettingResource;
use App\Services\CompanySettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanySettingsController extends Controller
{
    public function __construct(private readonly CompanySettingsService $settings)
    {
    }

    public function show(Request $request): CompanySettingResource
    {
        $company = $request->user()->company;
        $this->authorize('viewSettings', $company);

        return new CompanySettingResource($this->settings->forCompany($company));
    }

    public function update(UpdateCompanySettingsRequest $request): CompanySettingResource
    {
        $company = $request->user()->company;
        $this->authorize('updateSettings', $company);

        return new CompanySettingResource($this->settings->update($company, $request->settings()));
    }

    /** Reference values for the configuration screen. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'fuel_types' => UpdateCompanySettingsRequest::FUEL_TYPES,
            'notification_events' => array_map(fn (NotificationEvent $e) => ['value' => $e->value, 'label' => $e->label()], NotificationEvent::cases()),
            'days' => UpdateCompanySettingsRequest::DAYS,
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]]);
    }
}
