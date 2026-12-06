import { Link, NavLink, Navigate, Outlet } from 'react-router';
import { Fuel, Home, ListChecks, MapPinned, Menu, Route, Wallet, Wrench } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { Logo } from '@/components/ui/Logo';
import { ThemeToggle } from '@/components/ui/Misc';
import { can } from '@/lib/permissions';
import { cn } from '@/lib/utils';
import { AppShell, useCompanyLogo } from './AppShell';
import { companyNavigation, maintenanceNavigation, platformNavigation } from './navigation';

function useInterfaceSwitcher(current: 'app' | 'driver' | 'maintenance') {
  const user = useCurrentUser();
  const links: { label: string; to: string }[] = [];
  if (current !== 'app' && can(user, 'dashboard.view') && user.roles.some((r) => r !== 'driver' && r !== 'maintenance_manager')) {
    links.push({ label: 'Fleet management', to: '/app' });
  }
  if (current !== 'maintenance' && can(user, 'maintenance_portal.access')) links.push({ label: 'Maintenance', to: '/maintenance' });
  if (current !== 'driver' && can(user, 'driver_portal.access')) links.push({ label: 'Driver portal', to: '/driver' });
  return links;
}

export function CompanyLayout() {
  const user = useCurrentUser();
  const logo = useCompanyLogo();
  const switcher = useInterfaceSwitcher('app');
  // Customer accounts never see the back office; the API refuses them anyway.
  if (user.customer) return <Navigate to="/portal" replace />;
  return <AppShell navigation={companyNavigation} context={user.company?.name ?? 'Company'} contextLogo={logo} profilePath="/app/profile" switcher={switcher} />;
}

export function PlatformLayout() {
  return <AppShell navigation={platformNavigation} context="Platform administration" profilePath="/platform/profile" />;
}

export function MaintenanceLayout() {
  const user = useCurrentUser();
  const logo = useCompanyLogo();
  const switcher = useInterfaceSwitcher('maintenance');
  return (
    <AppShell
      navigation={maintenanceNavigation}
      context={user.company?.name ?? 'Maintenance'}
      contextLogo={logo}
      profilePath="/maintenance/profile"
      switcher={switcher}
    />
  );
}

/** Mobile-first driver portal: compact header + bottom tab bar. */
export function DriverLayout() {
  const user = useCurrentUser();
  const tabs = [
    { to: '/driver', label: 'Home', icon: Home, end: true },
    { to: '/driver/trips', label: 'My trips', icon: ListChecks, end: false },
    { to: '/driver/fuel', label: 'Fuel', icon: Fuel, end: false },
    { to: '/driver/more', label: 'More', icon: Menu, end: false },
  ];

  return (
    <div className="mx-auto flex min-h-dvh max-w-lg flex-col bg-canvas">
      <header className="sticky top-0 z-20 flex h-14 items-center justify-between border-b border-line bg-surface/90 px-4 backdrop-blur">
        <Logo />
        <div className="flex items-center gap-1">
          <span className="max-w-[140px] truncate text-xs font-medium text-ink-muted">{user.company?.name}</span>
          <ThemeToggle />
        </div>
      </header>
      <main className="flex-1 px-4 pb-28 pt-5">
        <Outlet />
      </main>
      <nav
        className="fixed inset-x-0 bottom-0 z-20 mx-auto max-w-lg border-t border-line bg-surface/95 backdrop-blur"
        style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
        aria-label="Driver navigation"
      >
        <ul className="grid" style={{ gridTemplateColumns: `repeat(${tabs.length}, minmax(0, 1fr))` }}>
          {tabs.map((t) => (
            <li key={t.to}>
              <NavLink
                to={t.to}
                end={t.end}
                className={({ isActive }) =>
                  cn('flex flex-col items-center gap-1 py-2 text-[11px] font-medium', isActive ? 'text-brand' : 'text-ink-faint')
                }
              >
                <t.icon className="h-5 w-5" />
                {t.label}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
    </div>
  );
}

const AUTH_POINTS = [
  { icon: Route, title: 'Dispatch without conflicts', text: 'Assign drivers and vehicles with overlap, licence and capacity checks built in.' },
  { icon: MapPinned, title: 'Follow every trip', text: 'Live positions, delivery proof and alerts for delays, speeding and route changes.' },
  { icon: Wrench, title: 'Stay ahead of maintenance', text: 'Preventive schedules, inspections and document expiry reminders.' },
  { icon: Wallet, title: 'Know your real costs', text: 'Fuel, maintenance and expenses with approvals and reports per vehicle.' },
];

/** Sign-in, registration and account screens: form on the left, product summary on the right. */
export function AuthLayout() {
  return (
    <div className="grid min-h-dvh bg-surface lg:grid-cols-[minmax(0,1fr)_minmax(0,44%)]">
      <div className="flex min-h-dvh flex-col">
        <header className="flex items-center justify-between px-6 py-5 sm:px-10">
          <Link to="/login" aria-label="FleetFlow home"><Logo /></Link>
          <ThemeToggle />
        </header>
        <main className="flex flex-1 justify-center px-6 pb-10 pt-4 sm:px-10 lg:items-center lg:pt-0">
          <div className="w-full max-w-[560px]">
            <Outlet />
          </div>
        </main>
        <footer className="flex flex-wrap items-center justify-between gap-2 px-6 pb-6 text-xs text-ink-faint sm:px-10">
          <span>© {new Date().getFullYear()} FleetFlow</span>
          <span>Fleet & logistics management</span>
        </footer>
      </div>

      <aside className="relative hidden border-l border-line bg-canvas lg:flex lg:flex-col lg:justify-center lg:px-14 xl:px-20">
        <div className="max-w-md">
          <span className="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1 text-xs font-medium text-ink-muted">
            <span className="h-1.5 w-1.5 rounded-full bg-brand" aria-hidden /> One platform for your whole fleet
          </span>
          <h2 className="mt-5 text-3xl font-semibold leading-tight text-ink">Vehicles, drivers and deliveries in one place.</h2>
          <p className="mt-3 text-[15px] leading-relaxed text-ink-muted">Plan trips, track them as they happen, and keep every cost and document under control.</p>
          <ul className="mt-10 space-y-6">
            {AUTH_POINTS.map((p) => (
              <li key={p.title} className="flex gap-4">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-line bg-surface text-brand">
                  <p.icon className="h-[18px] w-[18px]" />
                </span>
                <div>
                  <div className="text-sm font-semibold text-ink">{p.title}</div>
                  <div className="mt-0.5 text-sm text-ink-muted">{p.text}</div>
                </div>
              </li>
            ))}
          </ul>
        </div>
      </aside>
    </div>
  );
}
