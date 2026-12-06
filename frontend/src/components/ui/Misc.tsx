import { useEffect, useState, type ReactNode } from 'react';
import { Moon, Search, Sun } from 'lucide-react';
import { cn, initials } from '@/lib/utils';

export function Avatar({ name, src, size = 'md', className }: { name: string; src?: string | null | undefined; size?: 'sm' | 'md' | 'lg'; className?: string }) {
  const dims = { sm: 'h-8 w-8 text-[11px]', md: 'h-10 w-10 text-sm', lg: 'h-16 w-16 text-lg' }[size];
  return src ? (
    <img src={src} alt="" className={cn('shrink-0 rounded-full object-cover', dims, className)} />
  ) : (
    <span aria-hidden className={cn('flex shrink-0 items-center justify-center rounded-full bg-brand-soft font-semibold text-brand', dims, className)}>
      {initials(name)}
    </span>
  );
}

/** Debounced search box for list pages. */
export function SearchInput({ value, onChange, placeholder = 'Search…', className }: { value: string; onChange: (v: string) => void; placeholder?: string; className?: string }) {
  const [draft, setDraft] = useState(value);

  useEffect(() => setDraft(value), [value]);
  useEffect(() => {
    if (draft === value) return;
    const t = window.setTimeout(() => onChange(draft), 300);
    return () => window.clearTimeout(t);
  }, [draft, value, onChange]);

  return (
    <div className={cn('relative w-full sm:w-72', className)}>
      <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-faint" />
      <input
        type="search"
        value={draft}
        onChange={(e) => setDraft(e.target.value)}
        placeholder={placeholder}
        aria-label={placeholder}
        className="h-9 w-full rounded-lg border border-line-strong bg-surface pl-9 pr-3 text-sm placeholder:text-ink-faint focus:border-brand focus:outline-none focus:ring-3 focus:ring-brand/15"
      />
    </div>
  );
}

interface TabsProps<T extends string> {
  value: T;
  onChange: (v: T) => void;
  items: { value: T; label: ReactNode; count?: number | undefined }[];
  /** segmented = compact pill switch; underline = tab bar with a bottom border (page sections, list status filters). */
  variant?: 'segmented' | 'underline';
  /** Stretch the tabs to fill the full width (mobile screens). */
  fill?: boolean;
  className?: string;
}

export function Tabs<T extends string>({ value, onChange, items, variant = 'segmented', fill = false, className }: TabsProps<T>) {
  const underline = variant === 'underline';
  return (
    <div
      role="tablist"
      className={cn(
        'flex overflow-x-auto',
        underline ? 'gap-6 border-b border-line' : 'w-fit max-w-full gap-0.5 rounded-lg bg-surface-sunken p-0.5',
        fill && 'w-full',
        className,
      )}
    >
      {items.map((item) => {
        const active = item.value === value;
        return (
          <button
            key={item.value}
            role="tab"
            type="button"
            aria-selected={active}
            onClick={() => onChange(item.value)}
            className={cn(
              'flex shrink-0 items-center justify-center gap-2 whitespace-nowrap text-[13px] font-medium transition-colors',
              fill && 'flex-1',
              underline
                ? cn('-mb-px border-b-2 py-3', active ? 'border-brand text-ink' : 'border-transparent text-ink-muted hover:border-line-strong hover:text-ink')
                : cn('rounded-md px-3 py-1.5', active ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(16_24_40/0.08)]' : 'text-ink-muted hover:text-ink'),
            )}
          >
            {item.label}
            {item.count !== undefined && (
              <span className={cn('tabular rounded-full px-1.5 py-px text-[11px] leading-4', active ? 'bg-brand-soft text-brand' : 'bg-surface-sunken text-ink-muted')}>{item.count}</span>
            )}
          </button>
        );
      })}
    </div>
  );
}

export function useTheme() {
  const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'));
  const toggle = () => {
    const next = !dark;
    setDark(next);
    document.documentElement.classList.toggle('dark', next);
    try {
      localStorage.setItem('ff-theme', next ? 'dark' : 'light');
    } catch {
      /* ignore */
    }
  };
  return { dark, toggle };
}

export function ThemeToggle({ className }: { className?: string }) {
  const { dark, toggle } = useTheme();
  return (
    <button
      type="button"
      onClick={toggle}
      className={cn('rounded-lg p-2 text-ink-muted hover:bg-surface-sunken hover:text-ink', className)}
      aria-label={dark ? 'Switch to light mode' : 'Switch to dark mode'}
      title={dark ? 'Light mode' : 'Dark mode'}
    >
      {dark ? <Sun className="h-[18px] w-[18px]" /> : <Moon className="h-[18px] w-[18px]" />}
    </button>
  );
}

/** Definition list row used on detail pages. */
export function DetailRow({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="grid grid-cols-[minmax(110px,38%)_1fr] gap-4 py-2.5">
      <dt className="text-[13px] text-ink-muted">{label}</dt>
      <dd className="min-w-0 break-words text-sm text-ink">{children}</dd>
    </div>
  );
}
