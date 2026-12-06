<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Enums\NotificationEvent;
use App\Models\ExpenseCategory;
use App\Models\InspectionTemplate;
use App\Models\VehicleCategory;
use App\Support\Tenancy\TenantContext;

/**
 * Creates the default configuration for a newly approved company.
 * Idempotent: running it twice does not duplicate data.
 */
final class CompanyProvisioningService
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    /** @return array<string, array{in_app: bool, email: bool, sms: bool}> */
    public static function defaultNotificationPreferences(): array
    {
        $prefs = [];
        foreach (NotificationEvent::cases() as $event) {
            $prefs[$event->value] = $event->defaultChannels();
        }

        return $prefs;
    }

    public function provision(Company $company): void
    {
        $this->tenant->run($company->id, function () {
            if (! CompanySetting::query()->exists()) {
                $defaults = config('fleetflow.company_defaults');
                $defaults['notification_preferences'] = self::defaultNotificationPreferences();
                CompanySetting::query()->create($defaults);
            }

            if (! InspectionTemplate::query()->exists()) {
                foreach (config('fleetflow.default_inspection_templates') as $tpl) {
                    $template = InspectionTemplate::query()->create(['name' => $tpl['name'], 'type' => $tpl['type'], 'is_active' => true]);
                    foreach ($tpl['items'] as $i => [$label, $critical]) {
                        $template->items()->create([
                            'label' => $label, 'is_critical' => $critical, 'requires_photo_on_fail' => $critical, 'sort_order' => $i,
                        ]);
                    }
                }
            }

            foreach (config('fleetflow.default_expense_categories') as $category) {
                ExpenseCategory::query()->firstOrCreate(['name' => $category['name']], ['code' => $category['code'], 'is_active' => true]);
            }

            if (! VehicleCategory::query()->exists()) {
                foreach (config('fleetflow.default_vehicle_categories') as $category) {
                    VehicleCategory::query()->create($category + ['is_active' => true]);
                }
            }
        });
    }
}
