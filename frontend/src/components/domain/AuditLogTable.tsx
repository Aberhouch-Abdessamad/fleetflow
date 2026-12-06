import { useState } from 'react';
import type { UseQueryResult } from '@tanstack/react-query';
import { ChevronDown, ChevronRight, FileClock } from 'lucide-react';
import type { Paginated } from '@/types/api';
import type { AuditLog } from '@/types/models';
import { Badge, type Tone } from '@/components/ui/Badge';
import { Pagination } from '@/components/ui/DataTable';
import { TableSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { formatDateTime, humanize } from '@/lib/utils';

function actionTone(action: string): Tone {
  if (/failed|blocked|deactivated|rejected|deleted|bypass/.test(action)) return 'danger';
  if (/status_changed|roles|permissions|password/.test(action)) return 'warning';
  if (/created|registered|verified|login$/.test(action)) return 'success';
  return 'neutral';
}

function ValueDiff({ log }: { log: AuditLog }) {
  const keys = Array.from(new Set([...Object.keys(log.old_values ?? {}), ...Object.keys(log.new_values ?? {})]));
  const show = (v: unknown) => (v === null || v === undefined ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

  return (
    <div className="grid gap-4 text-[13px] md:grid-cols-2">
      {keys.length > 0 && (
        <table className="w-full">
          <thead>
            <tr className="text-left text-xs font-medium text-ink-muted">
              <th className="pb-1 pr-3 font-semibold">Field</th>
              <th className="pb-1 pr-3 font-semibold">Before</th>
              <th className="pb-1 font-semibold">After</th>
            </tr>
          </thead>
          <tbody>
            {keys.map((k) => (
              <tr key={k} className="align-top">
                <td className="py-1 pr-3 font-medium text-ink-muted">{humanize(k)}</td>
                <td className="py-1 pr-3 text-danger/90 break-all">{show(log.old_values?.[k])}</td>
                <td className="py-1 text-success break-all">{show(log.new_values?.[k])}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      <dl className="space-y-1 text-ink-muted">
        {log.metadata &&
          Object.entries(log.metadata).map(([k, v]) => (
            <div key={k}>
              <dt className="inline font-medium">{humanize(k)}: </dt>
              <dd className="inline text-ink">{show(v)}</dd>
            </div>
          ))}
        <div>
          <dt className="inline font-medium">IP: </dt>
          <dd className="inline text-ink">{log.ip_address ?? '—'}</dd>
        </div>
        {log.user_agent && (
          <div>
            <dt className="inline font-medium">Agent: </dt>
            <dd className="inline break-all text-ink">{log.user_agent}</dd>
          </div>
        )}
      </dl>
    </div>
  );
}

interface AuditLogTableProps {
  query: UseQueryResult<Paginated<AuditLog>>;
  onPageChange: (page: number) => void;
  showCompany?: boolean;
}

export function AuditLogTable({ query, onPageChange, showCompany = false }: AuditLogTableProps) {
  const [open, setOpen] = useState<number | null>(null);
  const { data, isLoading, error, refetch, isFetching } = query;

  if (error && !data) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !data) return <TableSkeleton />;
  if (data.data.length === 0) {
    return <EmptyState icon={<FileClock className="h-5 w-5" />} title="No activity found" description="Try widening the date range or clearing filters." />;
  }

  return (
    <div className={isFetching ? 'opacity-70 transition-opacity' : 'transition-opacity'}>
      <ul className="divide-y divide-line">
        {data.data.map((log) => {
          const expanded = open === log.id;
          const hasDetails = Boolean(log.old_values || log.new_values || log.metadata || log.ip_address);
          return (
            <li key={log.id}>
              <button
                type="button"
                className="flex w-full items-center gap-4 px-5 py-3.5 text-left hover:bg-surface-muted disabled:cursor-default"
                onClick={() => setOpen(expanded ? null : log.id)}
                disabled={!hasDetails}
                aria-expanded={hasDetails ? expanded : undefined}
              >
                <span className="w-4 text-ink-faint">{hasDetails && (expanded ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />)}</span>
                <span className="w-40 shrink-0 tabular text-[13px] text-ink-muted">{formatDateTime(log.created_at)}</span>
                <span className="min-w-0 flex-1">
                  <Badge tone={actionTone(log.action)}>{log.action}</Badge>
                  {log.subject_type && (
                    <span className="ml-2 text-[13px] text-ink-muted">
                      {log.subject_type} #{log.subject_id}
                    </span>
                  )}
                </span>
                {showCompany && <span className="hidden w-44 truncate text-[13px] text-ink-muted md:block">{log.company?.name ?? 'Platform'}</span>}
                <span className="hidden w-48 truncate text-right text-[13px] text-ink sm:block">{log.user?.name ?? 'System'}</span>
              </button>
              {expanded && (
                <div className="bg-surface-muted px-14 py-4">
                  <ValueDiff log={log} />
                </div>
              )}
            </li>
          );
        })}
      </ul>
      <Pagination meta={data.meta} onPageChange={onPageChange} />
    </div>
  );
}
