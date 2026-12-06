<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Single source of truth for every permission in the platform.
 *
 * Permissions for modules delivered in later phases are declared now so that
 * role definitions remain stable as modules are added.
 */
enum Permission: string
{
    // Platform (Super Admin only)
    case PlatformCompaniesView = 'platform.companies.view';
    case PlatformCompaniesReview = 'platform.companies.review';
    case PlatformCompaniesSuspend = 'platform.companies.suspend';
    case PlatformStatsView = 'platform.stats.view';
    case PlatformAuditLogsView = 'platform.audit_logs.view';
    case PlatformSettingsManage = 'platform.settings.manage';

    // Company administration
    case CompanyProfileView = 'company.profile.view';
    case CompanyProfileUpdate = 'company.profile.update';
    case CompanySettingsView = 'company.settings.view';
    case CompanySettingsUpdate = 'company.settings.update';
    case BranchesView = 'branches.view';
    case BranchesManage = 'branches.manage';
    case DepartmentsView = 'departments.view';
    case DepartmentsManage = 'departments.manage';
    case VehicleCategoriesManage = 'vehicle_categories.manage';
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDeactivate = 'users.deactivate';
    case UsersAssignRoles = 'users.assign_roles';
    case UsersResetPassword = 'users.reset_password';
    case RolesView = 'roles.view';
    case AuditLogsView = 'audit_logs.view';
    case DashboardView = 'dashboard.view';

    // Fleet (Phase 2)
    case VehiclesView = 'vehicles.view';
    case VehiclesManage = 'vehicles.manage';
    case VehicleDocumentsManage = 'vehicle_documents.manage';
    case DriversView = 'drivers.view';
    case DriversManage = 'drivers.manage';
    case DriverDocumentsManage = 'driver_documents.manage';

    // Operations (Phase 3–4)
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case OrdersView = 'orders.view';
    case OrdersManage = 'orders.manage';
    case TripsView = 'trips.view';
    case TripsManage = 'trips.manage';
    case TripsAssign = 'trips.assign';
    case TripsCancel = 'trips.cancel';
    case TrackingView = 'tracking.view';
    case InspectionsView = 'inspections.view';
    case InspectionsManage = 'inspections.manage';

    // Driver portal
    case DriverPortalAccess = 'driver_portal.access';
    case DriverTripsRespond = 'driver.trips.respond';
    case DriverTripsExecute = 'driver.trips.execute';
    case DriverInspectionsPerform = 'driver.inspections.perform';
    case DriverLocationShare = 'driver.location.share';
    case DriverIncidentsReport = 'driver.incidents.report';

    // Finance (Phase 5)
    case FuelView = 'fuel.view';
    case FuelSubmit = 'fuel.submit';
    case FuelReview = 'fuel.review';
    case ExpensesView = 'expenses.view';
    case ExpensesSubmit = 'expenses.submit';
    case ExpensesApprove = 'expenses.approve';
    case ExpensesPay = 'expenses.pay';

    // Maintenance (Phase 6)
    case MaintenancePortalAccess = 'maintenance_portal.access';
    // Customer portal (only ever granted to customer users)
    case CustomerPortalAccess = 'customer_portal.access';
    case CustomerPortalOrder = 'customer_portal.order';
    case MaintenanceView = 'maintenance.view';
    case MaintenanceRequest = 'maintenance.request';
    case MaintenanceManage = 'maintenance.manage';

    // Reports (Phase 7)
    case ReportsView = 'reports.view';
    case ReportsFinancial = 'reports.financial';
    case ReportsExport = 'reports.export';

    public function isPlatform(): bool
    {
        return str_starts_with($this->value, 'platform.');
    }

    public function group(): string
    {
        return explode('.', $this->value)[0];
    }

    /** @return list<self> */
    public static function tenant(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => ! $p->isPlatform()));
    }

    public function isCustomerPortal(): bool
    {
        return str_starts_with($this->value, 'customer_portal.');
    }

    /** @return list<self> */
    public static function platform(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->isPlatform()));
    }

    /** @return list<string> */
    public static function values(array $permissions): array
    {
        return array_map(fn (self $p) => $p->value, $permissions);
    }
}
