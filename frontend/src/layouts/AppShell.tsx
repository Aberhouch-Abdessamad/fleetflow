import { useEffect, useRef, useState, type ReactNode } from 'react';
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router';
import { AnimatePresence, motion } from 'framer-motion';
import { ChevronDown, LogOut, Menu, UserRound, X } from 'lucide-react';
import { useAuth, useCurrentUser } from '@/auth/AuthProvider';
import { useLogoUrl } from '@/api/company';
import { Avatar, ThemeToggle } from '@/components/ui/Misc';
import { Logo } from '@/components/ui/Logo';
import { can, ROLE_LABELS } from '@/lib/permissions';
import { cn } from '@/lib/utils';
import type { NavSection } from './navigation';

interface AppShellProps {
  navigation: NavSection[];
  /** Small label under the logo, e.g. "Platform" or the company name. */
  context: ReactNode;
  contextLogo?: string | null;
  profilePath: string;
  /** Links to other interfaces the user may switch to. */
  switcher?: { label: string; to: string }[];
}

export function AppShell({ navigation, context, contextLogo, profilePath, switcher = [] }: AppShellProps) {
  const user = useCurrentUser();
  const location = useLocation();
  const [mobileOpen, setMobileOpen] = useState(false);

  useEffect(() => setMobileOpen(false), [location.pathname]);

  const sections = navigation
    .map((s) => ({ ...s, items: s.items.filter((i) => !i.permission || can(user, i.permission)) }))
    .filter((s) => s.items.length > 0);

  const sidebar = (
    <div className="flex h-full flex-col border-r border-line bg-sidebar text-sidebar-ink">
      <div className="flex h-14 items-center justify-between px-4">
        <Logo />
        <button type="button" className="rounded-lg p-1.5 text-sidebar-ink hover:bg-sidebar-hover lg:hidden" onClick={() => setMobileOpen(false)} aria-label="Close menu">
          <X className="h-5 w-5" />
        </button>
      </div>

      <div className="mx-3 mb-3 flex items-center gap-2.5 rounded-lg border border-line px-2.5 py-2">
        {contextLogo ? (
          <img src={contextLogo} alt="" className="h-7 w-7 rounded-md bg-white object-contain p-0.5 ring-1 ring-line" />
        ) : (
          <span className="flex h-7 w-7 items-center justify-center rounded-md bg-surface-sunken text-[11px] font-semibold text-ink-muted">
            {typeof context === 'string' ? context.slice(0, 2).toUpperCase() : 'FF'}
          </span>
        )}
        <div className="min-w-0">
          <div className="truncate text-[13px] font-medium text-sidebar-ink-strong">{context}</div>
          <div className="truncate text-[11px] text-ink-faint">{user.roles.map((r) => ROLE_LABELS[r]).join(', ')}</div>
        </div>
      </div>

      <nav className="flex-1 space-y-5 overflow-y-auto px-3 pb-6 pt-1" aria-label="Main navigation">
        {sections.map((section) => (
          <div key={section.title}>
            <div className="mb-1 px-2.5 text-[11px] font-medium text-ink-faint">{section.title}</div>
            <ul className="space-y-px">
              {section.items.map((item) => (
                <li key={item.to}>
                  <NavLink
                    to={item.to}
                    end={item.end ?? false}
                    className={({ isActive }) =>
                      cn(
                        'flex items-center gap-2.5 rounded-md px-2.5 py-[7px] text-[13.5px] transition-colors',
                        isActive ? 'bg-brand-soft font-medium text-brand' : 'hover:bg-sidebar-hover hover:text-sidebar-ink-strong',
                      )
                    }
                  >
                    {({ isActive }) => (
                      <>
                        <item.icon className={cn('h-4 w-4 shrink-0', isActive ? 'text-brand' : 'text-ink-faint')} />
                        <span className="truncate">{item.label}</span>
                      </>
                    )}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>

      {switcher.length > 0 && (
        <div className="border-t border-line p-3">
          <div className="mb-1 px-2.5 text-[11px] font-medium text-ink-faint">Switch to</div>
          {switcher.map((s) => (
            <NavLink key={s.to} to={s.to} className="flex items-center justify-between rounded-md px-2.5 py-1.5 text-[13px] hover:bg-sidebar-hover hover:text-sidebar-ink-strong">
              {s.label} <span aria-hidden className="text-ink-faint">→</span>
            </NavLink>
          ))}
        </div>
      )}
    </div>
  );

  return (
    <div className="min-h-dvh">
      <aside className="no-print fixed inset-y-0 left-0 z-30 hidden w-[248px] lg:block">{sidebar}</aside>

      <AnimatePresence>
        {mobileOpen && (
          <div className="fixed inset-0 z-40 lg:hidden">
            <motion.div className="absolute inset-0 bg-black/40" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onClick={() => setMobileOpen(false)} />
            <motion.aside
              className="absolute inset-y-0 left-0 w-[280px] max-w-[85vw]"
              initial={{ x: -300 }}
              animate={{ x: 0 }}
              exit={{ x: -300 }}
              transition={{ type: 'tween', duration: 0.2 }}
            >
              {sidebar}
            </motion.aside>
          </div>
        )}
      </AnimatePresence>

      <div className="lg:pl-[248px] print:pl-0">
        <header className="no-print sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-line bg-surface/90 px-4 backdrop-blur sm:px-6 lg:px-8">
          <button type="button" className="rounded-lg p-2 text-ink-muted hover:bg-surface-sunken lg:hidden" onClick={() => setMobileOpen(true)} aria-label="Open menu">
            <Menu className="h-5 w-5" />
          </button>
          <div className="flex-1" />
          <ThemeToggle />
          <UserMenu profilePath={profilePath} />
        </header>

        <main className="mx-auto w-full max-w-[1360px] px-4 py-6 sm:px-6 lg:px-8">
          <Outlet />
        </main>
      </div>
    </div>
  );
}

export function UserMenu({ profilePath }: { profilePath: string }) {
  const user = useCurrentUser();
  const { logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onClick = (e: MouseEvent) => {
      if (!ref.current?.contains(e.target as Node)) setOpen(false);
    };
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
    document.addEventListener('mousedown', onClick);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onClick);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  return (
    <div ref={ref} className="relative">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-haspopup="menu"
        aria-expanded={open}
        className="flex items-center gap-2 rounded-lg py-1 pl-1 pr-1.5 hover:bg-surface-sunken"
      >
        <Avatar name={user.name} size="sm" />
        <span className="hidden text-left sm:block">
          <span className="block text-[13px] font-medium leading-tight text-ink">{user.name}</span>
          <span className="block text-[11px] leading-tight text-ink-faint">{user.email}</span>
        </span>
        <ChevronDown className="h-4 w-4 text-ink-faint" />
      </button>
      {open && (
        <div role="menu" className="absolute right-0 mt-2 w-56 overflow-hidden rounded-lg border border-line bg-surface py-1 shadow-pop">
          <button
            role="menuitem"
            type="button"
            className="flex w-full items-center gap-2.5 px-4 py-2.5 text-sm text-ink hover:bg-surface-muted"
            onClick={() => {
              setOpen(false);
              navigate(profilePath);
            }}
          >
            <UserRound className="h-4 w-4 text-ink-faint" /> My profile
          </button>
          <button
            role="menuitem"
            type="button"
            className="flex w-full items-center gap-2.5 px-4 py-2.5 text-sm text-danger hover:bg-surface-muted"
            onClick={() => void logout().then(() => navigate('/login'))}
          >
            <LogOut className="h-4 w-4" /> Sign out
          </button>
        </div>
      )}
    </div>
  );
}

/** Company logo URL for the sidebar (protected endpoint). */
export function useCompanyLogo(): string | null {
  const user = useCurrentUser();
  const { data } = useLogoUrl(user.company?.has_logo ? '/company/logo' : null);
  return data ?? null;
}
