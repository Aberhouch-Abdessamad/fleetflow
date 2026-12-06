import { formatDateTime, humanize } from '@/lib/utils';
import type { HistoryEntry } from '@/types/models';
import { DomainStatus } from './StatusBadges';

export function HistoryTimeline({ entries }: { entries: HistoryEntry[] }) {
  if (entries.length === 0) return <p className="text-sm text-ink-faint">No history yet.</p>;
  return (
    <ol className="relative ml-2 space-y-5 border-l border-line pl-6">
      {entries.map((h) => (
        <li key={h.id} className="relative">
          <span className="absolute -left-[31px] top-1 h-3 w-3 rounded-full border-2 border-surface bg-accent" aria-hidden />
          <div className="flex flex-wrap items-center gap-2 text-sm">
            {h.from && <><DomainStatus status={h.from} /><span className="text-ink-faint">→</span></>}
            <DomainStatus status={h.to} />
          </div>
          {h.note && <p className="mt-1 text-sm text-ink">{h.note}</p>}
          <p className="mt-0.5 text-xs text-ink-faint">{formatDateTime(h.created_at)} · {h.user?.name ?? 'System'}</p>
        </li>
      ))}
    </ol>
  );
}

export function priorityLabel(p: string): string {
  return humanize(p.toLowerCase());
}
