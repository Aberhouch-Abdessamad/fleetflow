<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Short, stable names stored in polymorphic *_type columns. Never rename a
 * key once data exists.
 */
final class MorphMap
{
    public const MAP = [
        'user' => \App\Models\User::class,
        'company' => \App\Models\Company::class,
        'company_setting' => \App\Models\CompanySetting::class,
        'branch' => \App\Models\Branch::class,
        'department' => \App\Models\Department::class,
        'vehicle_category' => \App\Models\VehicleCategory::class,
        'vehicle' => \App\Models\Vehicle::class,
        'driver' => \App\Models\Driver::class,
        'document' => \App\Models\Document::class,
        'document_version' => \App\Models\DocumentVersion::class,
        'attachment' => \App\Models\Attachment::class,
        'odometer_reading' => \App\Models\OdometerReading::class,
        'customer' => \App\Models\Customer::class,
        'customer_address' => \App\Models\CustomerAddress::class,
        'order' => \App\Models\Order::class,
        'trip' => \App\Models\Trip::class,
        'trip_stop' => \App\Models\TripStop::class,
        'trip_assignment' => \App\Models\TripAssignment::class,
        'delivery' => \App\Models\Delivery::class,
        'inspection' => \App\Models\Inspection::class,
        'inspection_item' => \App\Models\InspectionItem::class,
        'inspection_issue' => \App\Models\InspectionIssue::class,
        'incident' => \App\Models\Incident::class,
        'tracking_alert' => \App\Models\TrackingAlert::class,
        'geofence' => \App\Models\Geofence::class,
        'workshop' => \App\Models\Workshop::class,
        'maintenance_schedule' => \App\Models\MaintenanceSchedule::class,
        'maintenance_request' => \App\Models\MaintenanceRequest::class,
        'maintenance_record' => \App\Models\MaintenanceRecord::class,
        'expense_category' => \App\Models\ExpenseCategory::class,
        'fuel_record' => \App\Models\FuelRecord::class,
        'expense' => \App\Models\Expense::class,
    ];
}
