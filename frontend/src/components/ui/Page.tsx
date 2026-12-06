import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface Crumb {
  label: string;
  to?: string;
}

export function Breadcrumbs({ items }: { items: Crumb[] }) {
  return (
    <nav aria-label="Breadcrumb" className="mb-2">
      <ol className="flex flex-wrap items-center gap-1 text-xs font-medium text-ink-faint">
        {items.map((c, i) => (
          <li key={`${c.label}-${i}`} className="flex items-center gap-1">
            {i > 0 && <ChevronRight className="h-3 w-3" aria-hidden />}
            {c.to ? (
              <Link to={c.to} className="hover:text-ink">
                {c.label}
              </Link>
            ) : (
              <span aria-current="page" className="text-ink-muted">
                {c.label}
              </span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  );
}

interface PageHeaderProps {
  title: ReactNode;
  description?: ReactNode;
  breadcrumbs?: Crumb[];
  actions?: ReactNode;
  className?: string;
}

export function PageHeader({ title, description, breadcrumbs, actions, className }: PageHeaderProps) {
  return (
    <header className={cn('mb-6 flex flex-wrap items-end justify-between gap-x-4 gap-y-3', className)}>
      <div className="min-w-0">
        {breadcrumbs && <Breadcrumbs items={breadcrumbs} />}
        <h1 className="text-xl font-semibold text-ink sm:text-2xl">{title}</h1>
        {description && <p className="mt-1 max-w-2xl text-sm text-ink-muted">{description}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </header>
  );
}

interface StatCardProps {
  label: string;
  value: ReactNode;
  hint?: ReactNode;
  icon?: ReactNode;
  tone?: 'default' | 'brand';
}

export function StatCard({ label, value, hint, icon, tone = 'default' }: StatCardProps) {
  return (
    <div className="rounded-[var(--radius-card)] border border-line bg-surface p-5 shadow-card">
      <div className="flex items-center justify-between gap-3">
        <span className="text-[13px] font-medium text-ink-muted">{label}</span>
        {icon && <span className={cn('flex h-8 w-8 items-center justify-center rounded-lg [&_svg]:h-4 [&_svg]:w-4', tone === 'brand' ? 'bg-brand text-brand-ink' : 'bg-surface-sunken text-ink-muted')}>{icon}</span>}
      </div>
      <div className="mt-2 text-[26px] font-semibold leading-tight tracking-tight text-ink tabular">{value}</div>
      {hint && <div className="mt-1 text-[13px] text-ink-faint">{hint}</div>}
    </div>
  );
}

/** Row of key facts under a detail page header (label above value). */
export function KeyFacts({ items, className }: { items: { label: string; value: ReactNode; hint?: ReactNode }[]; className?: string }) {
  return (
    <dl className={cn('mb-6 grid grid-cols-2 overflow-hidden rounded-[var(--radius-card)] border border-line bg-surface shadow-card sm:grid-cols-3 lg:grid-flow-col lg:auto-cols-fr lg:grid-cols-none', className)}>
      {items.map((f) => (
        // Dividers drawn as 1px shadows; the card clips them at its outer edge.
        <div key={f.label} className="min-w-0 px-5 py-4 shadow-[1px_0_0_0_var(--line),0_1px_0_0_var(--line)]">
          <dt className="text-xs text-ink-muted">{f.label}</dt>
          <dd className="mt-1 text-sm font-semibold leading-snug text-ink">{f.value}</dd>
          {f.hint && <dd className="mt-0.5 truncate text-xs text-ink-faint">{f.hint}</dd>}
        </div>
      ))}
    </dl>
  );
}
