<?php

return [
    /*
    | Initial Super Admin created by the SuperAdminSeeder. Change the password
    | immediately after the first sign-in.
    */
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Platform Administrator'),
        'email' => env('SUPER_ADMIN_EMAIL', 'admin@fleetflow.test'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    'pagination' => [
        'default' => 15,
        'max' => 100,
    ],

    'uploads' => [
        'logo_max_kb' => 2048,
    ],

    /*
    | Defaults applied to a company's settings when it is approved.
    */
    'company_defaults' => [
        'timezone' => 'UTC',
        'currency' => 'USD',
        'distance_unit' => 'km',
        'fuel_types' => ['DIESEL', 'GASOLINE'],
        'working_hours' => [
            'monday' => ['enabled' => true, 'start' => '08:00', 'end' => '18:00'],
            'tuesday' => ['enabled' => true, 'start' => '08:00', 'end' => '18:00'],
            'wednesday' => ['enabled' => true, 'start' => '08:00', 'end' => '18:00'],
            'thursday' => ['enabled' => true, 'start' => '08:00', 'end' => '18:00'],
            'friday' => ['enabled' => true, 'start' => '08:00', 'end' => '18:00'],
            'saturday' => ['enabled' => false, 'start' => '08:00', 'end' => '13:00'],
            'sunday' => ['enabled' => false, 'start' => '08:00', 'end' => '13:00'],
        ],
        // Built from App\Enums\NotificationEvent at provisioning time.
        'notification_preferences' => null,
        'maintenance_rules' => [
            'reminder_days_before' => 14,
            'reminder_km_before' => 1000,
            'block_assignment_when_overdue' => true,
        ],
        'document_reminder_days' => [30, 14, 7],
        'block_assignment_on_expired_documents' => true,
        'require_pre_trip_inspection' => true,
        'allow_order_split' => false,
        'tracking' => [
            'demo_mode' => false,
            'speed_limit_kmh' => 90,
            'signal_loss_minutes' => 10,
            'unexpected_stop_minutes' => 20,
            'route_deviation_meters' => 1000,
            'min_update_interval_seconds' => 10,
        ],
    ],

    'max_odometer_jump' => 20000,

    /*
    | Fuel anomaly detection thresholds. Flags never block a submission; they
    | are shown to reviewers next to the record.
    */
    'fuel_anomaly' => [
        // Deviation from the vehicle's average L/100km (needs 3+ prior samples).
        'consumption_tolerance_pct' => 40,
        // Deviation from the company's median unit price for the fuel type (last 30 days).
        'price_tolerance_pct' => 25,
        'rapid_refill_hours' => 3,
        // A receipt photo is mandatory for submissions from the driver portal.
        'driver_receipt_required' => true,
    ],

    /*
    | Expense categories provisioned for every newly approved company. Coded
    | categories are used by automated workflows and cannot be deactivated.
    */
    'default_expense_categories' => [
        ['name' => 'Fuel', 'code' => 'FUEL'],
        ['name' => 'Maintenance & repairs', 'code' => 'MAINTENANCE'],
        ['name' => 'Tolls', 'code' => null],
        ['name' => 'Parking', 'code' => null],
        ['name' => 'Driver allowance', 'code' => null],
        ['name' => 'Insurance', 'code' => null],
        ['name' => 'Fines', 'code' => null],
        ['name' => 'Cleaning', 'code' => null],
        ['name' => 'Other', 'code' => null],
    ],

    /*
    | Vehicle categories provisioned for every newly approved company.
    | `license_category` is the minimum driving licence category required.
    */
    'default_vehicle_categories' => [
        ['type' => 'CAR', 'name' => 'Car', 'license_category' => 'B'],
        ['type' => 'VAN', 'name' => 'Van', 'license_category' => 'B'],
        ['type' => 'PICKUP', 'name' => 'Pickup', 'license_category' => 'B'],
        ['type' => 'TRUCK', 'name' => 'Truck', 'license_category' => 'C1'],
        ['type' => 'HEAVY_TRUCK', 'name' => 'Heavy Truck', 'license_category' => 'CE'],
        ['type' => 'MOTORCYCLE', 'name' => 'Motorcycle', 'license_category' => 'A'],
        ['type' => 'BUS', 'name' => 'Bus', 'license_category' => 'D'],
        ['type' => 'OTHER', 'name' => 'Other', 'license_category' => null],
    ],

    /*
    | Inspection checklists provisioned for new companies. [label, is_critical]
    | A failed critical item blocks the trip and takes the vehicle out of service.
    */
    'default_inspection_templates' => [
        [
            'name' => 'Standard pre-trip check',
            'type' => 'PRE_TRIP',
            'items' => [
                ['Tires (pressure, tread, damage)', true],
                ['Brakes', true],
                ['Headlights', true],
                ['Indicators', false],
                ['Mirrors', false],
                ['Engine condition (warnings, leaks, noises)', true],
                ['Oil level', false],
                ['Fuel level', false],
                ['Vehicle body', false],
                ['Emergency equipment (triangle, vest, extinguisher, first aid)', true],
            ],
        ],
        [
            'name' => 'Standard post-trip check',
            'type' => 'POST_TRIP',
            'items' => [
                ['Tires (pressure, tread, damage)', true],
                ['Brakes', true],
                ['Lights and indicators', false],
                ['New body damage', false],
                ['Warning lights on dashboard', true],
                ['Cargo area empty and clean', false],
            ],
        ],
    ],
];
