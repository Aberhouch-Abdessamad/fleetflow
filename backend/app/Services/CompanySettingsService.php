<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CompanySettingsService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyProvisioningService $provisioning,
    ) {
    }

    public function forCompany(Company $company): CompanySetting
    {
        $settings = CompanySetting::query()->first();

        if ($settings === null) {
            $this->provisioning->provision($company);
            $settings = CompanySetting::query()->firstOrFail();
        }

        return $settings;
    }

    /** @param  array<string, mixed>  $data */
    public function update(Company $company, array $data): CompanySetting
    {
        return DB::transaction(function () use ($company, $data) {
            $settings = $this->forCompany($company);
            $original = $settings->getAttributes();

            // Merge nested maps so partial updates do not wipe other keys.
            foreach (['working_hours', 'notification_preferences', 'maintenance_rules', 'tracking'] as $key) {
                if (isset($data[$key]) && is_array($data[$key])) {
                    $data[$key] = array_replace_recursive($settings->{$key} ?? [], $data[$key]);
                }
            }

            $settings->fill($data);
            $settings->save();

            $this->audit->logChanges('company.settings_updated', $settings, $original);

            return $settings;
        });
    }
}
