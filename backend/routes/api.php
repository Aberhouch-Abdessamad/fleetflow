<?php

use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Http\Controllers\Api\V1\Company\AuditLogController;
use App\Http\Controllers\Api\V1\Company\BranchController;
use App\Http\Controllers\Api\V1\Company\CompanyProfileController;
use App\Http\Controllers\Api\V1\Company\CompanySettingsController;
use App\Http\Controllers\Api\V1\Company\DashboardController;
use App\Http\Controllers\Api\V1\Company\DepartmentController;
use App\Http\Controllers\Api\V1\Company\RoleController;
use App\Http\Controllers\Api\V1\Company\UserController;
use App\Http\Controllers\Api\V1\Company\VehicleCategoryController;
use App\Http\Controllers\Api\V1\Driver\DriverExecutionController;
use App\Http\Controllers\Api\V1\Driver\DriverPortalController;
use App\Http\Controllers\Api\V1\Execution\IncidentController;
use App\Http\Controllers\Api\V1\Execution\InspectionController;
use App\Http\Controllers\Api\V1\Execution\TrackingController;
use App\Http\Controllers\Api\V1\Fleet\DocumentController;
use App\Http\Controllers\Api\V1\Fleet\DriverController;
use App\Http\Controllers\Api\V1\Fleet\FleetOptionsController;
use App\Http\Controllers\Api\V1\Fleet\VehicleController;
use App\Http\Controllers\Api\V1\Operations\CustomerController;
use App\Http\Controllers\Api\V1\Operations\DispatchController;
use App\Http\Controllers\Api\V1\Operations\OrderController;
use App\Http\Controllers\Api\V1\Operations\TripController;
use App\Http\Controllers\Api\V1\Platform\PlatformAuditLogController;
use App\Http\Controllers\Api\V1\Public\TrackingController as PublicTrackingController;
use App\Http\Controllers\Api\V1\Platform\PlatformCompanyController;
use App\Http\Controllers\Api\V1\Platform\PlatformStatsController;
use App\Models\DocumentVersion;
use App\Models\InspectionIssue;
use App\Models\InspectionTemplate;
use App\Models\TrackingAlert;
use App\Models\User;
use App\Http\Controllers\Api\V1\Finance\ExpenseCategoryController;
use App\Http\Controllers\Api\V1\Finance\ExpenseController;
use App\Http\Controllers\Api\V1\Finance\FuelController;
use App\Http\Controllers\Api\V1\Maintenance\MaintenanceController;
use App\Http\Controllers\Api\V1\Maintenance\RecordController as MaintenanceRecordController;
use App\Http\Controllers\Api\V1\Maintenance\ScheduleController as MaintenanceScheduleController;
use App\Http\Controllers\Api\V1\Maintenance\WorkshopController;
use App\Http\Controllers\Api\V1\Fleet\VehicleActivityController;
use App\Http\Controllers\Api\V1\Reports\ReportController;
use App\Http\Controllers\Api\V1\Operations\CustomerPortalUserController;
use App\Http\Controllers\Api\V1\Portal\PortalController;
use App\Http\Controllers\Api\V1\Portal\PortalOrderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FleetFlow API v1  (prefix: /api/v1 — see bootstrap/app.php)
|--------------------------------------------------------------------------
*/

// Tenant-scoped binding: {user} only resolves inside the caller's company.
// Staff accounts only: customer portal users are managed from the customer page.
Route::bind('user', fn (string $value) => User::query()->forCurrentCompany()->whereNull('customer_id')->findOrFail((int) $value));
Route::bind('version', fn (string $value) => DocumentVersion::query()->findOrFail((int) $value));
Route::bind('issue', fn (string $value) => InspectionIssue::query()->findOrFail((int) $value));
Route::bind('template', fn (string $value) => InspectionTemplate::query()->findOrFail((int) $value));
Route::bind('alert', fn (string $value) => TrackingAlert::query()->findOrFail((int) $value));

// ---------------------------------------------------------------- Public auth
Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register-company', [RegistrationController::class, 'store']);
    Route::post('forgot-password', [PasswordResetController::class, 'forgot']);
    Route::post('reset-password', [PasswordResetController::class, 'reset']);
});

// Customer tracking by opaque token (no authentication, heavily limited).
Route::get('public/track/{token}', [PublicTrackingController::class, 'show'])->middleware('throttle:30,1');

// ------------------------------------------------------- Authenticated (any)
Route::middleware(['auth:sanctum', 'user.active', 'throttle:api'])->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('profile', [AuthController::class, 'updateProfile']);
        Route::put('password', [AuthController::class, 'updatePassword']);
    });

    // ------------------------------------------------------------ Platform
    Route::prefix('platform')->middleware('super_admin')->group(function () {
        Route::get('stats', PlatformStatsController::class);
        Route::get('companies', [PlatformCompanyController::class, 'index']);
        Route::get('companies/{company}', [PlatformCompanyController::class, 'show']);
        Route::get('companies/{company}/logo', [PlatformCompanyController::class, 'logo']);
        Route::post('companies/{company}/approve', [PlatformCompanyController::class, 'approve']);
        Route::post('companies/{company}/reject', [PlatformCompanyController::class, 'reject']);
        Route::post('companies/{company}/suspend', [PlatformCompanyController::class, 'suspend']);
        Route::post('companies/{company}/activate', [PlatformCompanyController::class, 'activate']);
        Route::get('audit-logs', [PlatformAuditLogController::class, 'index']);
    });

    // ------------------------------------------------------ Customer portal
    Route::prefix('portal')->middleware(['company.active', 'portal'])->group(function () {
        Route::get('account', [PortalController::class, 'account']);
        Route::get('logo', [CompanyProfileController::class, 'logo']);
        Route::get('addresses', [PortalController::class, 'addresses']);
        Route::post('addresses', [PortalController::class, 'storeAddress']);
        Route::put('addresses/{address}', [PortalController::class, 'updateAddress'])->whereNumber('address');
        Route::delete('addresses/{address}', [PortalController::class, 'destroyAddress'])->whereNumber('address');
        Route::get('orders/stats', [PortalOrderController::class, 'stats']);
        Route::get('orders', [PortalOrderController::class, 'index']);
        Route::post('orders', [PortalOrderController::class, 'store'])
            ->middleware(['permission:'.\App\Enums\Permission::CustomerPortalOrder->value, 'throttle:30,1']);
        Route::get('orders/{order}', [PortalOrderController::class, 'show'])->whereNumber('order');
        Route::post('orders/{order}/cancel', [PortalOrderController::class, 'cancel'])->whereNumber('order');
        Route::get('orders/{order}/evidence/{attachment}', [PortalOrderController::class, 'evidence'])->whereNumber(['order', 'attachment']);
    });

    // ---------------------------------------------------- Tenant (company)
    // `staff` keeps customer portal accounts out of every back-office and driver endpoint.
    Route::middleware(['company.active', 'staff'])->group(function () {
        Route::get('dashboard/overview', [DashboardController::class, 'overview']);

        Route::get('company', [CompanyProfileController::class, 'show']);
        Route::put('company', [CompanyProfileController::class, 'update']);
        Route::get('company/logo', [CompanyProfileController::class, 'logo']);
        Route::post('company/logo', [CompanyProfileController::class, 'uploadLogo']);
        Route::get('company/settings', [CompanySettingsController::class, 'show']);
        Route::put('company/settings', [CompanySettingsController::class, 'update']);
        Route::get('company/settings/options', [CompanySettingsController::class, 'options']);

        Route::apiResource('branches', BranchController::class);
        Route::apiResource('departments', DepartmentController::class);
        Route::get('vehicle-categories/options', [VehicleCategoryController::class, 'options']);
        Route::apiResource('vehicle-categories', VehicleCategoryController::class)
            ->parameters(['vehicle-categories' => 'vehicle_category']);

        Route::apiResource('users', UserController::class)->except('destroy');
        Route::post('users/{user}/activate', [UserController::class, 'activate']);
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate']);
        Route::post('users/{user}/send-password-reset', [UserController::class, 'sendPasswordReset']);
        Route::put('users/{user}/roles', [UserController::class, 'syncRoles']);
        Route::put('users/{user}/permissions', [UserController::class, 'syncPermissions']);

        Route::get('roles', [RoleController::class, 'roles']);
        Route::get('permissions', [RoleController::class, 'permissions']);

        Route::get('audit-logs', [AuditLogController::class, 'index']);

        // ------------------------------------------------ Fleet (Phase 2)
        Route::get('fleet/options', FleetOptionsController::class);

        Route::get('vehicles/summary', [VehicleController::class, 'summary']);
        Route::apiResource('vehicles', VehicleController::class);
        Route::post('vehicles/{vehicle}/status', [VehicleController::class, 'changeStatus']);
        Route::get('vehicles/{vehicle}/mileage', [VehicleController::class, 'mileage']);
        Route::post('vehicles/{vehicle}/mileage', [VehicleController::class, 'recordMileage']);
        Route::get('vehicles/{vehicle}/photos', [VehicleController::class, 'photos']);
        Route::post('vehicles/{vehicle}/photos', [VehicleController::class, 'uploadPhoto']);
        Route::get('vehicles/{vehicle}/documents', [DocumentController::class, 'forVehicle']);
        Route::post('vehicles/{vehicle}/documents', [DocumentController::class, 'uploadForVehicle']);

        Route::get('drivers/summary', [DriverController::class, 'summary']);
        Route::apiResource('drivers', DriverController::class);
        Route::post('drivers/{driver}/approve', [DriverController::class, 'approve']);
        Route::post('drivers/{driver}/status', [DriverController::class, 'changeStatus']);
        Route::post('drivers/{driver}/account', [DriverController::class, 'linkAccount']);
        Route::post('drivers/{driver}/photo', [DriverController::class, 'uploadPhoto']);
        Route::get('drivers/{driver}/documents', [DocumentController::class, 'forDriver']);
        Route::post('drivers/{driver}/documents', [DocumentController::class, 'uploadForDriver']);

        Route::get('documents', [DocumentController::class, 'index']);
        Route::post('document-versions/{version}/verify', [DocumentController::class, 'verify']);
        Route::post('document-versions/{version}/reject', [DocumentController::class, 'reject']);
        Route::get('document-versions/{version}/file', [DocumentController::class, 'file']);

        // ------------------------------------------- Operations (Phase 3)
        Route::apiResource('customers', CustomerController::class);
        Route::post('customers/{customer}/addresses', [CustomerController::class, 'storeAddress']);
        Route::get('customers/{customer}/portal-users', [CustomerPortalUserController::class, 'index']);
        Route::post('customers/{customer}/portal-users', [CustomerPortalUserController::class, 'store']);
        Route::put('customers/{customer}/portal-users/{portalUser}', [CustomerPortalUserController::class, 'update'])->whereNumber('portalUser');
        Route::put('customer-addresses/{address}', [CustomerController::class, 'updateAddress']);
        Route::delete('customer-addresses/{address}', [CustomerController::class, 'destroyAddress']);

        Route::get('orders/summary', [OrderController::class, 'summary']);
        Route::apiResource('orders', OrderController::class)->except('destroy');
        Route::post('orders/{order}/confirm', [OrderController::class, 'confirm']);
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
        Route::post('orders/{order}/resolve-failure', [OrderController::class, 'resolveFailure']);

        Route::get('dispatch/board', [DispatchController::class, 'board']);
        Route::get('trips/calendar', [TripController::class, 'calendar']);
        Route::apiResource('trips', TripController::class)->except('destroy');
        Route::post('trips/{trip}/schedule', [TripController::class, 'schedule']);
        Route::post('trips/{trip}/cancel', [TripController::class, 'cancel']);
        Route::post('trips/{trip}/orders', [TripController::class, 'linkOrders']);
        Route::delete('trips/{trip}/orders/{order}', [TripController::class, 'unlinkOrder']);
        Route::put('trips/{trip}/stops/order', [TripController::class, 'reorderStops']);
        Route::get('trips/{trip}/availability', [TripController::class, 'availability']);
        Route::post('trips/{trip}/assign', [TripController::class, 'assign']);
        Route::post('trips/{trip}/unassign', [TripController::class, 'unassign']);
        Route::post('trips/{trip}/fail', [TripController::class, 'fail']);

        // ------------------------------------------- Execution (Phase 4)
        Route::get('inspections/checklist', [InspectionController::class, 'checklist']);
        Route::get('inspection-templates', [InspectionController::class, 'templates']);
        Route::post('inspection-templates', [InspectionController::class, 'saveTemplate']);
        Route::put('inspection-templates/{template}', [InspectionController::class, 'saveTemplate']);
        Route::get('inspections', [InspectionController::class, 'index']);
        Route::post('inspections', [InspectionController::class, 'store']);
        Route::get('inspections/{inspection}', [InspectionController::class, 'show']);
        Route::post('inspections/{inspection}/review', [InspectionController::class, 'review']);
        Route::post('inspection-issues/{issue}/resolve', [InspectionController::class, 'resolveIssue']);

        Route::get('incidents', [IncidentController::class, 'index']);
        Route::post('incidents', [IncidentController::class, 'store']);
        Route::get('incidents/{incident}', [IncidentController::class, 'show']);
        Route::post('incidents/{incident}/acknowledge', [IncidentController::class, 'acknowledge']);
        Route::post('incidents/{incident}/resolve', [IncidentController::class, 'resolve']);

        Route::get('tracking/live', [TrackingController::class, 'live']);
        Route::get('tracking/alerts', [TrackingController::class, 'alerts']);
        Route::post('tracking/alerts/{alert}/acknowledge', [TrackingController::class, 'acknowledge']);
        Route::get('tracking/trips/{trip}', [TrackingController::class, 'trail']);
        Route::post('tracking/trips/{trip}/demo-step', [TrackingController::class, 'demoStep']);
        Route::get('geofences', [TrackingController::class, 'geofences']);
        Route::post('geofences', [TrackingController::class, 'saveGeofence']);
        Route::put('geofences/{geofence}', [TrackingController::class, 'saveGeofence']);
        Route::delete('geofences/{geofence}', [TrackingController::class, 'deleteGeofence']);

        // Finance
        Route::get('fuel-records/analytics', [FuelController::class, 'analytics']);
        Route::get('fuel-records', [FuelController::class, 'index']);
        Route::post('fuel-records', [FuelController::class, 'store']);
        Route::get('fuel-records/{fuelRecord}', [FuelController::class, 'show']);
        Route::post('fuel-records/{fuelRecord}/review', [FuelController::class, 'review']);

        Route::get('expense-categories', [ExpenseCategoryController::class, 'index']);
        Route::post('expense-categories', [ExpenseCategoryController::class, 'store']);
        Route::put('expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update']);

        Route::get('expenses/summary', [ExpenseController::class, 'summary']);
        Route::get('expenses', [ExpenseController::class, 'index']);
        Route::post('expenses', [ExpenseController::class, 'store']);
        Route::get('expenses/{expense}', [ExpenseController::class, 'show']);
        Route::put('expenses/{expense}', [ExpenseController::class, 'update']);
        Route::post('expenses/{expense}/receipts', [ExpenseController::class, 'addReceipts']);
        Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve']);
        Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject']);
        Route::post('expenses/{expense}/pay', [ExpenseController::class, 'pay']);
        Route::post('expenses/{expense}/void', [ExpenseController::class, 'void']);
        Route::post('expenses/{expense}/correct', [ExpenseController::class, 'correct']);

        // Reports
        Route::get('reports/{type}', [ReportController::class, 'show'])->whereIn('type', \App\Services\Reports\ReportService::TYPES);
        Route::get('reports/{type}/export', [ReportController::class, 'export'])->whereIn('type', \App\Services\Reports\ReportService::TYPES)->middleware('throttle:20,1');
        Route::get('vehicles/{vehicle}/activity', VehicleActivityController::class);

        // Maintenance
        Route::get('maintenance/overview', [MaintenanceController::class, 'overview']);
        Route::get('maintenance/calendar', [MaintenanceController::class, 'calendar']);
        Route::get('maintenance/requests', [MaintenanceController::class, 'index']);
        Route::post('maintenance/requests', [MaintenanceController::class, 'store']);
        Route::get('maintenance/requests/{maintenanceRequest}', [MaintenanceController::class, 'show']);
        Route::put('maintenance/requests/{maintenanceRequest}', [MaintenanceController::class, 'update']);
        Route::post('maintenance/requests/{maintenanceRequest}/approve', [MaintenanceController::class, 'approve']);
        Route::post('maintenance/requests/{maintenanceRequest}/reject', [MaintenanceController::class, 'reject']);
        Route::post('maintenance/requests/{maintenanceRequest}/cancel', [MaintenanceController::class, 'cancel']);
        Route::post('maintenance/requests/{maintenanceRequest}/start', [MaintenanceController::class, 'start']);
        Route::post('maintenance/requests/{maintenanceRequest}/complete', [MaintenanceController::class, 'complete']);
        Route::get('maintenance/records/costs', [MaintenanceRecordController::class, 'costs']);
        Route::get('maintenance/records', [MaintenanceRecordController::class, 'index']);
        Route::get('maintenance/records/{maintenanceRecord}', [MaintenanceRecordController::class, 'show']);
        Route::get('maintenance/schedules', [MaintenanceScheduleController::class, 'index']);
        Route::post('maintenance/schedules', [MaintenanceScheduleController::class, 'store']);
        Route::put('maintenance/schedules/{maintenanceSchedule}', [MaintenanceScheduleController::class, 'update']);
        Route::delete('maintenance/schedules/{maintenanceSchedule}', [MaintenanceScheduleController::class, 'destroy']);
        Route::get('workshops', [WorkshopController::class, 'index']);
        Route::post('workshops', [WorkshopController::class, 'store']);
        Route::put('workshops/{workshop}', [WorkshopController::class, 'update']);

        // Driver portal: always scoped to the signed-in driver.
        Route::prefix('driver')->group(function () {
            Route::get('me', [DriverPortalController::class, 'me']);
            Route::get('trips', [DriverPortalController::class, 'trips']);
            Route::get('trips/{trip}', [DriverPortalController::class, 'show']);
            Route::post('trips/{trip}/accept', [DriverPortalController::class, 'accept']);
            Route::post('trips/{trip}/reject', [DriverPortalController::class, 'reject']);
            Route::get('trips/{trip}/checklist', [DriverExecutionController::class, 'checklist']);
            Route::post('trips/{trip}/inspections', [DriverExecutionController::class, 'inspect']);
            Route::post('trips/{trip}/start', [DriverExecutionController::class, 'start']);
            Route::post('trips/{trip}/stops/{stop}/arrive', [DriverExecutionController::class, 'arrive']);
            Route::post('trips/{trip}/stops/{stop}/delivery', [DriverExecutionController::class, 'deliver']);
            Route::post('trips/{trip}/delay', [DriverExecutionController::class, 'delay']);
            Route::post('trips/{trip}/resume', [DriverExecutionController::class, 'resume']);
            Route::post('trips/{trip}/finish', [DriverExecutionController::class, 'finish']);
            Route::post('trips/{trip}/locations', [DriverExecutionController::class, 'locations'])->middleware('throttle:60,1');
            Route::get('inspections', [DriverExecutionController::class, 'inspections']);
            Route::get('incidents', [DriverExecutionController::class, 'incidents']);
            Route::post('fuel', [FuelController::class, 'storeAsDriver'])->middleware('permission:'.\App\Enums\Permission::FuelSubmit->value);
        });

        Route::get('attachments/{attachment}', [AttachmentController::class, 'show']);
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy']);
    });
});
