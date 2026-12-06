<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Enums\DocumentType;
use App\Enums\DriverStatus;
use App\Enums\VehicleStatus;
use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\VehicleCategory;
use App\Support\LicenseCategories;
use Illuminate\Http\JsonResponse;

/** Reference data for fleet forms. */
class FleetOptionsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $docType = fn (DocumentType $t) => ['value' => $t->value, 'label' => $t->label(), 'mandatory' => $t->isMandatory(), 'requires_expiry' => $t->requiresExpiry()];

        return response()->json(['data' => [
            'fuel_types' => CompanySetting::query()->value('fuel_types') ?? config('fleetflow.company_defaults.fuel_types'),
            'vehicle_categories' => VehicleCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type', 'license_category']),
            'license_categories' => LicenseCategories::ALL,
            'vehicle_statuses' => array_map(fn ($s) => $s->value, VehicleStatus::cases()),
            'driver_statuses' => array_map(fn ($s) => $s->value, DriverStatus::cases()),
            'vehicle_document_types' => array_map($docType, DocumentType::vehicleTypes()),
            'driver_document_types' => array_map($docType, DocumentType::driverTypes()),
        ]]);
    }
}
