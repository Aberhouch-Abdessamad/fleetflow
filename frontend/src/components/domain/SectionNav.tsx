import { NavLink } from 'react-router';
import { can } from '@/lib/permissions';
import { cn } from '@/lib/utils';
import { useAuth } from '@/auth/AuthProvider';

export interface SectionLink {
  to: string;
  label: string;
  permission?: string | string[];
  end?: boolean;
}

/** Route-based tabs for multi-page sections (Company & Branches, Settings). */
export function SectionNav({ links }: { links: SectionLink[] }) {
  const { user } = useAuth();
  const visible = links.filter((l) => !l.permission || can(user, l.permission));

  return (
    <nav className="mb-6 flex gap-1 overflow-x-auto border-b border-line" aria-label="Section">
      {visible.map((l) => (
        <NavLink
          key={l.to}
          to={l.to}
          end={l.end ?? true}
          className={({ isActive }) =>
            cn(
              '-mb-px whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-semibold transition-colors',
              isActive ? 'border-accent text-ink' : 'border-transparent text-ink-muted hover:text-ink',
            )
          }
        >
          {l.label}
        </NavLink>
      ))}
    </nav>
  );
}
