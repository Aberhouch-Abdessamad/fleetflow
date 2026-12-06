import { NavLink, Outlet, useNavigate } from 'react-router';
import { Home, MapPin, Package, Plus } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { useLogoUrl } from '@/api/company';
import { Button } from '@/components/ui/Button';
import { ThemeToggle } from '@/components/ui/Misc';
import { cn } from '@/lib/utils';
import { UserMenu } from './AppShell';

const LINKS = [
  { to: '/portal', label: 'Home', icon: Home, end: true },
  { to: '/portal/orders', label: 'Orders', icon: Package, end: false },
  { to: '/portal/addresses', label: 'Addresses', icon: MapPin, end: false },
];

/** Customer portal: a simple top-bar layout branded with the transport company. */
export function PortalLayout() {
  const user = useCurrentUser();
  const navigate = useNavigate();
  const logo = useLogoUrl(user.company?.has_logo ? '/portal/logo' : null).data ?? null;
  const provider = user.company?.name ?? 'Your transport provider';

  return (
    <div className="flex min-h-dvh flex-col bg-canvas">
      <header className="sticky top-0 z-30 border-b border-line bg-surface/95 backdrop-blur">
        <div className="mx-auto flex h-14 max-w-6xl items-center gap-6 px-4 sm:px-6">
          <NavLink to="/portal" className="flex min-w-0 items-center gap-2.5">
            {logo ? (
              <img src={logo} alt="" className="h-8 w-8 rounded-md bg-white object-contain p-0.5 ring-1 ring-line" />
            ) : (
              <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-brand text-sm font-semibold text-brand-ink">{provider.charAt(0).toUpperCase()}</span>
            )}
            <span className="min-w-0 leading-tight">
              <span className="block truncate text-sm font-semibold text-ink">{provider}</span>
              <span className="block text-[11px] text-ink-faint">Customer portal</span>
            </span>
          </NavLink>

          <nav className="hidden items-center gap-1 md:flex" aria-label="Portal navigation">
            {LINKS.map((l) => (
              <NavLink key={l.to} to={l.to} end={l.end}
                className={({ isActive }) => cn('rounded-md px-3 py-1.5 text-sm transition-colors', isActive ? 'bg-brand-soft font-medium text-brand' : 'text-ink-muted hover:bg-surface-sunken hover:text-ink')}>
                {l.label}
              </NavLink>
            ))}
          </nav>

          <div className="ml-auto flex items-center gap-1.5">
            <Button size="sm" className="hidden sm:inline-flex" icon={<Plus className="h-4 w-4" />} onClick={() => navigate('/portal/orders/new')}>New order</Button>
            <ThemeToggle />
            <UserMenu profilePath="/portal/profile" />
          </div>
        </div>
      </header>

      <main className="mx-auto w-full max-w-6xl flex-1 px-4 pb-28 pt-6 sm:px-6 md:pb-10">
        <Outlet />
      </main>

      {/* Phone navigation */}
      <nav className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 backdrop-blur md:hidden" style={{ paddingBottom: 'env(safe-area-inset-bottom)' }} aria-label="Portal navigation">
        <ul className="grid grid-cols-4">
          {LINKS.slice(0, 2).map((l) => (
            <li key={l.to}>
              <NavLink to={l.to} end={l.end} className={({ isActive }) => cn('flex flex-col items-center gap-1 py-2 text-[11px] font-medium', isActive ? 'text-brand' : 'text-ink-faint')}>
                <l.icon className="h-5 w-5" />{l.label}
              </NavLink>
            </li>
          ))}
          <li>
            <NavLink to="/portal/orders/new" className={({ isActive }) => cn('flex flex-col items-center gap-1 py-2 text-[11px] font-medium', isActive ? 'text-brand' : 'text-ink-faint')}>
              <span className="-mt-0.5 flex h-6 w-6 items-center justify-center rounded-full bg-brand text-brand-ink"><Plus className="h-4 w-4" /></span>New order
            </NavLink>
          </li>
          <li>
            <NavLink to="/portal/addresses" className={({ isActive }) => cn('flex flex-col items-center gap-1 py-2 text-[11px] font-medium', isActive ? 'text-brand' : 'text-ink-faint')}>
              <MapPin className="h-5 w-5" />Addresses
            </NavLink>
          </li>
        </ul>
      </nav>
    </div>
  );
}
