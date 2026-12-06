import type { LucideIcon } from 'lucide-react';
import { AlertTriangle, BarChart3, CalendarClock, CalendarDays, Fuel, History, Receipt, Warehouse, Wrench, Building2, CalendarRange, ClipboardCheck, MapPinned, Contact, FileClock, Gauge, IdCard, Inbox, Layers, Package, Route, Settings, ShieldCheck, Truck, Users } from 'lucide-react';

export interface NavItem {
  label: string;
  to: string;
  icon: LucideIcon;
  /** User needs at least one of these permissions to see the item. */
  permission?: string | string[];
  /** Match nested routes as active (default true except for index routes). */
  end?: boolean;
}

export interface NavSection {
  title: string;
  items: NavItem[];
}

/*
 * Only modules that are implemented appear here. Each later phase adds its
 * entries (Live Tracking, Trip Planning, Vehicles, Drivers, Maintenance…), so
 * the navigation never contains dead links.
 */
export const companyNavigation: NavSection[] = [
  {
    title: 'Main',
    items: [
      { label: 'Overview', to: '/app', icon: Gauge, permission: 'dashboard.view', end: true },
      { label: 'Live Tracking', to: '/app/tracking', icon: MapPinned, permission: 'tracking.view' },
      { label: 'Trip Planning', to: '/app/dispatch', icon: CalendarRange, permission: 'trips.view' },
      { label: 'Orders & Deliveries', to: '/app/orders', icon: Package, permission: 'orders.view' },
      { label: 'Customers', to: '/app/customers', icon: Contact, permission: 'customers.view' },
    ],
  },
  {
    title: 'Fleet Operations',
    items: [
      { label: 'Vehicles', to: '/app/vehicles', icon: Truck, permission: 'vehicles.view' },
      { label: 'Drivers', to: '/app/drivers', icon: IdCard, permission: 'drivers.view' },
      { label: 'Trips', to: '/app/trips', icon: Route, permission: 'trips.view' },
      { label: 'Inspections', to: '/app/inspections', icon: ClipboardCheck, permission: 'inspections.view' },
      { label: 'Incidents', to: '/app/incidents', icon: AlertTriangle, permission: ['trips.view', 'vehicles.view'] },
      { label: 'Maintenance', to: '/maintenance', icon: Wrench, permission: 'maintenance_portal.access' },
    ],
  },
  {
    title: 'Finance & Analytics',
    items: [
      { label: 'Fuel', to: '/app/fuel', icon: Fuel, permission: ['fuel.view', 'fuel.review'] },
      { label: 'Expenses', to: '/app/expenses', icon: Receipt, permission: ['expenses.view', 'expenses.approve', 'expenses.submit'] },
      { label: 'Reports', to: '/app/reports', icon: BarChart3, permission: 'reports.view' },
    ],
  },
  {
    title: 'Administration',
    items: [
      { label: 'Company & Branches', to: '/app/company', icon: Building2, permission: ['company.profile.view', 'branches.view'] },
      { label: 'Users & Permissions', to: '/app/users', icon: Users, permission: 'users.view' },
      { label: 'Audit Logs', to: '/app/audit-logs', icon: FileClock, permission: 'audit_logs.view' },
      { label: 'Settings', to: '/app/settings', icon: Settings, permission: 'company.settings.view' },
    ],
  },
];

export const platformNavigation: NavSection[] = [
  {
    title: 'Platform',
    items: [
      { label: 'Overview', to: '/platform', icon: Gauge, end: true },
      { label: 'Companies', to: '/platform/companies', icon: Building2 },
      { label: 'Company Approvals', to: '/platform/approvals', icon: Inbox },
    ],
  },
  {
    title: 'Governance',
    items: [{ label: 'Audit Logs', to: '/platform/audit-logs', icon: ShieldCheck }],
  },
];

export const maintenanceNavigation: NavSection[] = [
  {
    title: 'Maintenance',
    items: [
      { label: 'Overview', to: '/maintenance', icon: Layers, end: true },
      { label: 'Requests', to: '/maintenance/requests', icon: Wrench },
      { label: 'Calendar', to: '/maintenance/calendar', icon: CalendarDays },
      { label: 'Preventive schedules', to: '/maintenance/schedules', icon: CalendarClock },
      { label: 'Vehicles', to: '/maintenance/vehicles', icon: Truck },
    ],
  },
  {
    title: 'Records',
    items: [
      { label: 'History & costs', to: '/maintenance/history', icon: History },
      { label: 'Workshops', to: '/maintenance/workshops', icon: Warehouse },
      { label: 'Inspections', to: '/app/inspections', icon: ClipboardCheck, permission: ['inspections.view', 'maintenance.view'] },
    ],
  },
];
