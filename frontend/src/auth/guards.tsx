import type { ReactNode } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router';
import { can, homePathFor } from '@/lib/permissions';
import { FullPageLoader } from '@/components/ui/Spinner';
import { ForbiddenState } from '@/components/ui/States';
import { useAuth } from './AuthProvider';

/** Requires a signed-in user. */
export function RequireAuth() {
  const { status } = useAuth();
  const location = useLocation();

  if (status === 'loading') return <FullPageLoader />;
  if (status === 'guest') return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />;

  return <Outlet />;
}

/** Only for guests (sign-in, registration). Signed-in users go to their home. */
export function GuestOnly() {
  const { status, user } = useAuth();

  if (status === 'loading') return <FullPageLoader />;
  if (status === 'authenticated' && user) return <Navigate to={homePathFor(user)} replace />;

  return <Outlet />;
}

export function RequireSuperAdmin() {
  const { user } = useAuth();
  if (!user?.is_super_admin) return <Navigate to={user ? homePathFor(user) : '/login'} replace />;
  return <Outlet />;
}

/** Tenant areas: the user must belong to an ACTIVE company. */
export function RequireActiveCompany() {
  const { user } = useAuth();
  if (!user) return <Navigate to="/login" replace />;
  if (user.is_super_admin) return <Navigate to="/platform" replace />;
  if (!user.company || user.company.status !== 'ACTIVE') return <Navigate to="/account-status" replace />;
  return <Outlet />;
}

/** Renders children only when the user holds at least one of the permissions. */
export function RequirePermission({ permission, children }: { permission: string | string[]; children: ReactNode }) {
  const { user } = useAuth();
  if (!can(user, permission)) return <ForbiddenState />;
  return <>{children}</>;
}

export function HomeRedirect() {
  const { user, status } = useAuth();
  if (status === 'loading') return <FullPageLoader />;
  return <Navigate to={user ? homePathFor(user) : '/login'} replace />;
}
