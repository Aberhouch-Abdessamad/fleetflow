<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Permission as P;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case CompanyAdmin = 'company_admin';
    case FleetManager = 'fleet_manager';
    case Dispatcher = 'dispatcher';
    case Driver = 'driver';
    case MaintenanceManager = 'maintenance_manager';
    case Accountant = 'accountant';
    case Viewer = 'viewer';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::CompanyAdmin => 'Company Admin',
            self::FleetManager => 'Fleet Manager',
            self::Dispatcher => 'Dispatcher',
            self::Driver => 'Driver',
            self::MaintenanceManager => 'Maintenance Manager',
            self::Accountant => 'Accountant',
            self::Viewer => 'Viewer',
            self::Customer => 'Customer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Manages the platform, companies and global settings.',
            self::CompanyAdmin => 'Full control over the company, its users and configuration.',
            self::FleetManager => 'Manages vehicles, documents, inspections and maintenance.',
            self::Dispatcher => 'Plans trips, manages orders and assigns drivers and vehicles.',
            self::Driver => 'Executes assigned trips through the driver portal.',
            self::MaintenanceManager => 'Handles maintenance requests, repairs and workshops.',
            self::Accountant => 'Reviews expenses, fuel costs and financial reports.',
            self::Viewer => 'Read-only access to company information.',
            self::Customer => 'A customer contact using the customer portal to place and follow orders.',
        };
    }

    public function isPlatform(): bool
    {
        return $this === self::SuperAdmin;
    }

    /**
     * Roles staff can give through user management. Customer accounts are
     * created only from a customer's page, so they are never assignable here.
     *
     * @return list<self>
     */
    public static function assignableByCompany(): array
    {
        return array_values(array_filter(self::cases(), fn (self $r) => ! $r->isPlatform() && $r !== self::Customer));
    }

    /**
     * Default permissions granted to each system role.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        $readOnlyCompany = [
            P::DashboardView, P::CompanyProfileView, P::BranchesView, P::DepartmentsView,
        ];

        return match ($this) {
            self::SuperAdmin => P::platform(),

            self::CompanyAdmin => array_values(array_filter(
                P::tenant(),
                // Company admins manage the company; they do not use the driver portal.
                fn (P $p) => ! str_starts_with($p->value, 'driver.') && $p !== P::DriverPortalAccess && ! $p->isCustomerPortal(),
            )),

            self::FleetManager => [
                ...$readOnlyCompany, P::CompanySettingsView, P::VehicleCategoriesManage, P::UsersView,
                P::VehiclesView, P::VehiclesManage, P::VehicleDocumentsManage,
                P::DriversView, P::DriversManage, P::DriverDocumentsManage,
                P::TripsView, P::TrackingView,
                P::InspectionsView, P::InspectionsManage,
                P::MaintenancePortalAccess, P::MaintenanceView, P::MaintenanceRequest, P::MaintenanceManage,
                P::FuelView, P::FuelReview, P::ExpensesView, P::ExpensesSubmit, P::ReportsView,
            ],

            self::Dispatcher => [
                ...$readOnlyCompany, P::UsersView,
                P::VehiclesView, P::DriversView,
                P::CustomersView, P::CustomersManage, P::OrdersView, P::OrdersManage,
                P::TripsView, P::TripsManage, P::TripsAssign, P::TripsCancel, P::TrackingView,
                P::InspectionsView, P::MaintenanceRequest, P::ReportsView,
            ],

            self::Driver => [
                P::DriverPortalAccess, P::DriverTripsRespond, P::DriverTripsExecute,
                P::DriverInspectionsPerform, P::DriverLocationShare, P::DriverIncidentsReport,
                P::FuelSubmit, P::ExpensesSubmit, P::MaintenanceRequest,
            ],

            self::MaintenanceManager => [
                ...$readOnlyCompany, P::MaintenancePortalAccess,
                P::VehiclesView, P::InspectionsView,
                P::MaintenanceView, P::MaintenanceRequest, P::MaintenanceManage,
                P::ReportsView,
            ],

            self::Accountant => [
                ...$readOnlyCompany, P::CompanySettingsView, P::VehiclesView, P::DriversView, P::TripsView,
                P::FuelView, P::FuelReview, P::ExpensesView, P::ExpensesApprove, P::ExpensesPay,
                P::MaintenanceView, P::ReportsView, P::ReportsFinancial, P::ReportsExport,
            ],

            self::Customer => [P::CustomerPortalAccess, P::CustomerPortalOrder],

            self::Viewer => [
                ...$readOnlyCompany, P::CompanySettingsView, P::UsersView,
                P::VehiclesView, P::DriversView, P::CustomersView, P::OrdersView,
                P::TripsView, P::TrackingView, P::InspectionsView, P::MaintenanceView,
                P::FuelView, P::ExpensesView, P::ReportsView,
            ],
        };
    }
}
