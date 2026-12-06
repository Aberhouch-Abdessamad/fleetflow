import { lazy, Suspense, type ComponentType, type ReactNode } from 'react';
import { createBrowserRouter, useRouteError } from 'react-router';
import { GuestOnly, HomeRedirect, RequireActiveCompany, RequireAuth, RequirePermission, RequireSuperAdmin } from '@/auth/guards';
import { Spinner } from '@/components/ui/Spinner';
import { ErrorState } from '@/components/ui/States';
import { AuthLayout, CompanyLayout, DriverLayout, MaintenanceLayout, PlatformLayout } from '@/layouts/Layouts';
import { PortalLayout } from '@/layouts/PortalLayout';

/** Route-level code splitting with a consistent loading state. */
function page(loader: () => Promise<{ default: ComponentType<object> }>) {
  const Component = lazy(loader);
  return (
    <Suspense
      fallback={
        <div className="flex justify-center py-24">
          <Spinner className="h-6 w-6" />
        </div>
      }
    >
      <Component />
    </Suspense>
  );
}

function guarded(permission: string | string[], element: ReactNode) {
  return <RequirePermission permission={permission}>{element}</RequirePermission>;
}

function RouteError() {
  const error = useRouteError();
  return (
    <div className="mx-auto max-w-lg py-20">
      <ErrorState error={error} onRetry={() => window.location.reload()} />
    </div>
  );
}

const CompaniesPage = lazy(() => import('@/pages/platform/CompaniesPage'));
const ProfilePage = lazy(() => import('@/pages/shared/ProfilePage'));

export const router = createBrowserRouter([
  {
    errorElement: <RouteError />,
    children: [
      { index: true, element: <HomeRedirect /> },

      // Guests only
      {
        element: <GuestOnly />,
        children: [
          {
            element: <AuthLayout />,
            children: [
              { path: 'login', element: page(() => import('@/pages/auth/LoginPage')) },
              { path: 'register', element: page(() => import('@/pages/auth/RegisterCompanyPage')) },
              { path: 'forgot-password', element: page(() => import('@/pages/auth/ForgotPasswordPage')) },
            ],
          },
        ],
      },

      // Public customer tracking
      { path: 'track/:token', element: page(() => import('@/pages/shared/PublicTrackingPage')) },

      // Link targets from e-mails
      {
        element: <AuthLayout />,
        children: [{ path: 'reset-password', element: page(() => import('@/pages/auth/ResetPasswordPage')) }],
      },

      // Signed in
      {
        element: <RequireAuth />,
        children: [
          {
            element: <AuthLayout />,
            children: [{ path: 'account-status', element: page(() => import('@/pages/auth/AccountStatusPage')) }],
          },

          // Super Admin
          {
            path: 'platform',
            element: <RequireSuperAdmin />,
            children: [
              {
                element: <PlatformLayout />,
                children: [
                  { index: true, element: page(() => import('@/pages/platform/PlatformOverviewPage')) },
                  { path: 'companies', element: <Suspense fallback={null}><CompaniesPage /></Suspense> },
                  { path: 'approvals', element: <Suspense fallback={null}><CompaniesPage approvals /></Suspense> },
                  { path: 'companies/:id', element: page(() => import('@/pages/platform/CompanyDetailPage')) },
                  { path: 'audit-logs', element: page(() => import('@/pages/platform/PlatformAuditLogsPage')) },
                  { path: 'profile', element: <Suspense fallback={null}><ProfilePage /></Suspense> },
                ],
              },
            ],
          },

          // Company tenants
          {
            element: <RequireActiveCompany />,
            children: [
              {
                path: 'app',
                element: <CompanyLayout />,
                children: [
                  { index: true, element: guarded('dashboard.view', page(() => import('@/pages/company/OverviewPage'))) },
                  {
                    path: 'company',
                    element: guarded(['company.profile.view', 'branches.view'], page(() => import('@/pages/company/CompanySection'))),
                    children: [
                      { index: true, element: guarded('company.profile.view', page(() => import('@/pages/company/CompanyProfilePage'))) },
                      { path: 'branches', element: guarded('branches.view', page(() => import('@/pages/company/BranchesPage'))) },
                      { path: 'departments', element: guarded('departments.view', page(() => import('@/pages/company/DepartmentsPage'))) },
                    ],
                  },
                  { path: 'vehicles', element: guarded('vehicles.view', page(() => import('@/pages/fleet/VehiclesPage'))) },
                  { path: 'vehicles/:id', element: guarded(['vehicles.view', 'maintenance_portal.access'], page(() => import('@/pages/fleet/VehicleDetailPage'))) },
                  { path: 'drivers', element: guarded('drivers.view', page(() => import('@/pages/fleet/DriversPage'))) },
                  { path: 'drivers/:id', element: guarded('drivers.view', page(() => import('@/pages/fleet/DriverDetailPage'))) },
                  { path: 'dispatch', element: guarded('trips.view', page(() => import('@/pages/operations/DispatchPage'))) },
                  { path: 'trips', element: guarded('trips.view', page(() => import('@/pages/operations/TripsPage'))) },
                  { path: 'trips/:id', element: guarded('trips.view', page(() => import('@/pages/operations/TripDetailPage'))) },
                  { path: 'orders', element: guarded('orders.view', page(() => import('@/pages/operations/OrdersPage'))) },
                  { path: 'orders/:id', element: guarded('orders.view', page(() => import('@/pages/operations/OrderDetailPage'))) },
                  { path: 'customers', element: guarded(['customers.view', 'orders.view'], page(() => import('@/pages/operations/CustomersPage'))) },
                  { path: 'customers/:id', element: guarded(['customers.view', 'orders.view'], page(() => import('@/pages/operations/CustomerDetailPage'))) },
                  { path: 'fuel', element: guarded(['fuel.view', 'fuel.review', 'vehicles.manage'], page(() => import('@/pages/finance/FuelPage'))) },
                  { path: 'fuel/:id', element: guarded(['fuel.view', 'fuel.review', 'vehicles.manage'], page(() => import('@/pages/finance/FuelDetailPage'))) },
                  { path: 'expenses', element: guarded(['expenses.view', 'expenses.approve', 'expenses.submit'], page(() => import('@/pages/finance/ExpensesPage'))) },
                  { path: 'expenses/:id', element: guarded(['expenses.view', 'expenses.approve', 'expenses.submit'], page(() => import('@/pages/finance/ExpenseDetailPage'))) },
                  { path: 'reports', element: guarded('reports.view', page(() => import('@/pages/reports/ReportsPage'))) },
                  { path: 'tracking', element: guarded('tracking.view', page(() => import('@/pages/execution/LiveTrackingPage'))) },
                  { path: 'inspections', element: guarded(['inspections.view', 'maintenance.view'], page(() => import('@/pages/execution/InspectionsPage'))) },
                  { path: 'inspections/:id', element: guarded(['inspections.view', 'maintenance.view'], page(() => import('@/pages/execution/InspectionDetailPage'))) },
                  { path: 'incidents', element: guarded(['trips.view', 'vehicles.view'], page(() => import('@/pages/execution/IncidentsPage'))) },
                  { path: 'incidents/:id', element: guarded(['trips.view', 'vehicles.view'], page(() => import('@/pages/execution/IncidentDetailPage'))) },
                  { path: 'documents', element: guarded(['vehicles.view', 'drivers.view'], page(() => import('@/pages/fleet/DocumentsPage'))) },
                  { path: 'users', element: guarded('users.view', page(() => import('@/pages/company/UsersPage'))) },
                  { path: 'users/:id', element: guarded('users.view', page(() => import('@/pages/company/UserDetailPage'))) },
                  { path: 'audit-logs', element: guarded('audit_logs.view', page(() => import('@/pages/company/AuditLogsPage'))) },
                  {
                    path: 'settings',
                    element: guarded('company.settings.view', page(() => import('@/pages/company/SettingsSection'))),
                    children: [
                      { index: true, element: page(() => import('@/pages/company/CompanySettingsPage')) },
                      { path: 'vehicle-categories', element: page(() => import('@/pages/company/VehicleCategoriesPage')) },
                    ],
                  },
                  { path: 'profile', element: <Suspense fallback={null}><ProfilePage /></Suspense> },
                ],
              },
              {
                path: 'portal',
                element: guarded('customer_portal.access', <PortalLayout />),
                children: [
                  { index: true, element: page(() => import('@/pages/portal/PortalHomePage')) },
                  { path: 'orders', element: page(() => import('@/pages/portal/PortalOrdersPage')) },
                  { path: 'orders/new', element: guarded('customer_portal.order', page(() => import('@/pages/portal/PortalNewOrderPage'))) },
                  { path: 'orders/:id', element: page(() => import('@/pages/portal/PortalOrderDetailPage')) },
                  { path: 'addresses', element: page(() => import('@/pages/portal/PortalAddressesPage')) },
                  { path: 'profile', element: <Suspense fallback={null}><ProfilePage /></Suspense> },
                ],
              },
              {
                path: 'driver',
                element: guarded('driver_portal.access', <DriverLayout />),
                children: [
                  { index: true, element: page(() => import('@/pages/driver/DriverHomePage')) },
                  { path: 'trips', element: page(() => import('@/pages/driver/DriverTripsPage')) },
                  { path: 'trips/:id', element: page(() => import('@/pages/driver/DriverTripPage')) },
                  { path: 'inspections', element: page(() => import('@/pages/driver/DriverInspectionsPage')) },
                  { path: 'incidents', element: page(() => import('@/pages/driver/DriverIncidentsPage')) },
                  { path: 'fuel', element: page(() => import('@/pages/driver/DriverFuelPage')) },
                  { path: 'expenses', element: page(() => import('@/pages/driver/DriverExpensesPage')) },
                  { path: 'more', element: page(() => import('@/pages/driver/DriverMorePage')) },
                  { path: 'profile', element: <Suspense fallback={null}><ProfilePage compact /></Suspense> },
                ],
              },
              {
                path: 'maintenance',
                element: guarded('maintenance_portal.access', <MaintenanceLayout />),
                children: [
                  { index: true, element: page(() => import('@/pages/maintenance/MaintenanceHomePage')) },
                  { path: 'requests', element: page(() => import('@/pages/maintenance/RequestsPage')) },
                  { path: 'requests/:id', element: page(() => import('@/pages/maintenance/RequestDetailPage')) },
                  { path: 'calendar', element: page(() => import('@/pages/maintenance/CalendarPage')) },
                  { path: 'schedules', element: page(() => import('@/pages/maintenance/SchedulesPage')) },
                  { path: 'vehicles', element: page(() => import('@/pages/maintenance/MaintenanceVehiclesPage')) },
                  { path: 'history', element: page(() => import('@/pages/maintenance/HistoryPage')) },
                  { path: 'workshops', element: page(() => import('@/pages/maintenance/WorkshopsPage')) },
                  { path: 'profile', element: <Suspense fallback={null}><ProfilePage /></Suspense> },
                ],
              },
            ],
          },
        ],
      },

      {
        path: '*',
        element: (
          <div className="mx-auto max-w-2xl px-6">{page(() => import('@/pages/shared/NotFoundPage'))}</div>
        ),
      },
    ],
  },
]);
