import type { AuthUser, RoleName } from '@/types/models';

export const ROLE_LABELS: Record<RoleName, string> = {
  super_admin: 'Super Admin',
  company_admin: 'Company Admin',
  fleet_manager: 'Fleet Manager',
  dispatcher: 'Dispatcher',
  driver: 'Driver',
  maintenance_manager: 'Maintenance Manager',
  accountant: 'Accountant',
  viewer: 'Viewer',
  customer: 'Customer',
};

export function can(user: AuthUser | null | undefined, permission: string | string[]): boolean {
  if (!user) return false;
  const required = Array.isArray(permission) ? permission : [permission];
  return required.some((p) => user.permissions.includes(p));
}

/** Where a user lands after sign-in, based on what they may access. */
export function homePathFor(user: AuthUser): string {
  if (user.is_super_admin) return '/platform';
  if (!user.company || user.company.status !== 'ACTIVE') return '/account-status';
  if (user.customer || can(user, 'customer_portal.access')) return '/portal';
  if (can(user, 'dashboard.view') && !user.roles.includes('maintenance_manager')) return '/app';
  if (can(user, 'maintenance_portal.access')) return '/maintenance';
  if (can(user, 'driver_portal.access')) return '/driver';
  return '/app/profile';
}
