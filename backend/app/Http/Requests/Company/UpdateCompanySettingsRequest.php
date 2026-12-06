<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Http\Requests\ApiRequest;
use App\Enums\NotificationEvent;
use Illuminate\Validation\Rule;

class UpdateCompanySettingsRequest extends ApiRequest
{
    public const FUEL_TYPES = ['DIESEL', 'GASOLINE', 'ELECTRIC', 'HYBRID', 'LPG', 'CNG', 'HYDROGEN'];

    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];


    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'currency' => ['sometimes', 'required', 'string', 'size:3', 'alpha', 'uppercase'],
            'distance_unit' => ['sometimes', 'required', Rule::in(['km', 'mi'])],

            'fuel_types' => ['sometimes', 'required', 'array', 'min:1'],
            'fuel_types.*' => ['distinct', Rule::in(self::FUEL_TYPES)],

            'working_hours' => ['sometimes', 'required', 'array'],

            'notification_preferences' => ['sometimes', 'required', 'array'],

            'maintenance_rules' => ['sometimes', 'required', 'array'],
            'maintenance_rules.reminder_days_before' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'maintenance_rules.reminder_km_before' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'maintenance_rules.block_assignment_when_overdue' => ['sometimes', 'boolean'],

            'document_reminder_days' => ['sometimes', 'required', 'array', 'min:1', 'max:6'],
            'document_reminder_days.*' => ['integer', 'distinct', 'min:1', 'max:365'],

            'tracking' => ['sometimes', 'required', 'array'],
            'tracking.demo_mode' => ['sometimes', 'boolean'],
            'tracking.speed_limit_kmh' => ['sometimes', 'integer', 'min:10', 'max:250'],
            'tracking.signal_loss_minutes' => ['sometimes', 'integer', 'min:1', 'max:240'],
            'tracking.unexpected_stop_minutes' => ['sometimes', 'integer', 'min:1', 'max:480'],
            'tracking.route_deviation_meters' => ['sometimes', 'integer', 'min:100', 'max:50000'],
            'tracking.min_update_interval_seconds' => ['sometimes', 'integer', 'min:5', 'max:600'],

            'block_assignment_on_expired_documents' => ['sometimes', 'boolean'],
            'require_pre_trip_inspection' => ['sometimes', 'boolean'],
            'allow_order_split' => ['sometimes', 'boolean'],
        ];

        foreach (self::DAYS as $day) {
            $rules["working_hours.{$day}"] = ['sometimes', 'array'];
            $rules["working_hours.{$day}.enabled"] = ['required_with:working_hours.'.$day, 'boolean'];
            $rules["working_hours.{$day}.start"] = ['required_with:working_hours.'.$day, 'date_format:H:i'];
            $rules["working_hours.{$day}.end"] = ['required_with:working_hours.'.$day, 'date_format:H:i', "after:working_hours.{$day}.start"];
        }

        foreach (NotificationEvent::values() as $event) {
            $rules["notification_preferences.{$event}"] = ['sometimes', 'array'];
            $rules["notification_preferences.{$event}.in_app"] = ['sometimes', 'boolean'];
            $rules["notification_preferences.{$event}.email"] = ['sometimes', 'boolean'];
            $rules["notification_preferences.{$event}.sms"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $data = $this->validated();

        // Drop unknown keys inside nested maps.
        if (isset($data['working_hours'])) {
            $data['working_hours'] = array_intersect_key($data['working_hours'], array_flip(self::DAYS));
        }

        if (isset($data['notification_preferences'])) {
            $data['notification_preferences'] = array_intersect_key($data['notification_preferences'], array_flip(NotificationEvent::values()));
        }

        if (isset($data['tracking'])) {
            $data['tracking'] = array_intersect_key($data['tracking'], config('fleetflow.company_defaults.tracking'));
        }

        if (isset($data['document_reminder_days'])) {
            $days = array_map('intval', $data['document_reminder_days']);
            rsort($days);
            $data['document_reminder_days'] = $days;
        }

        return $data;
    }
}
