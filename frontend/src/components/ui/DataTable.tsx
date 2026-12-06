import type { ReactNode } from 'react';
import { ArrowDown, ArrowUp, ArrowUpDown, ChevronLeft, ChevronRight } from 'lucide-react';
import type { PaginationMeta } from '@/types/api';
import { cn } from '@/lib/utils';
import { TableSkeleton } from './Skeleton';
import { EmptyState, ErrorState } from './States';

export interface Column<T> {
  key: string;
  header: ReactNode;
  cell: (row: T) => ReactNode;
  /** Server-side sort field; omit for non-sortable columns. */
  sortKey?: string;
  className?: string;
  headerClassName?: string;
}

interface DataTableProps<T> {
  columns: Column<T>[];
  rows: T[] | undefined;
  rowKey: (row: T) => string | number;
  loading?: boolean;
  fetching?: boolean;
  error?: unknown;
  onRetry?: () => void;
  sort?: string | undefined;
  onSortChange?: (sort: string) => void;
  meta?: PaginationMeta | undefined;
  onPageChange?: (page: number) => void;
  onRowClick?: (row: T) => void;
  empty?: ReactNode;
}

export function DataTable<T>({
  columns,
  rows,
  rowKey,
  loading,
  fetching,
  error,
  onRetry,
  sort,
  onSortChange,
  meta,
  onPageChange,
  onRowClick,
  empty,
}: DataTableProps<T>) {
  if (error && !rows) return <ErrorState error={error} onRetry={onRetry} />;
  if (loading && !rows) return <TableSkeleton columns={Math.min(columns.length, 5)} />;
  if (rows && rows.length === 0) return <>{empty ?? <EmptyState title="Nothing here yet" />}</>;

  const toggleSort = (key: string) => {
    if (!onSortChange) return;
    onSortChange(sort === key ? `-${key}` : key);
  };

  return (
    <div className={cn('transition-opacity', fetching && 'opacity-70')}>
      <div className="overflow-x-auto">
        <table className="w-full min-w-[640px] text-left text-sm">
          <thead>
            <tr className="border-b border-line bg-surface-muted">
              {columns.map((c) => {
                const active = sort === c.sortKey || sort === `-${c.sortKey}`;
                const desc = sort === `-${c.sortKey}`;
                return (
                  <th
                    key={c.key}
                    scope="col"
                    aria-sort={active ? (desc ? 'descending' : 'ascending') : undefined}
                    className={cn('whitespace-nowrap px-5 py-2.5 text-xs font-medium text-ink-muted', c.headerClassName)}
                  >
                    {c.sortKey && onSortChange ? (
                      <button type="button" onClick={() => toggleSort(c.sortKey as string)} className="inline-flex items-center gap-1 hover:text-ink">
                        {c.header}
                        {active ? desc ? <ArrowDown className="h-3 w-3" /> : <ArrowUp className="h-3 w-3" /> : <ArrowUpDown className="h-3 w-3 opacity-50" />}
                      </button>
                    ) : (
                      c.header
                    )}
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody className="divide-y divide-line">
            {rows?.map((row) => (
              <tr
                key={rowKey(row)}
                onClick={onRowClick ? () => onRowClick(row) : undefined}
                className={cn('transition-colors', onRowClick && 'cursor-pointer hover:bg-surface-muted')}
              >
                {columns.map((c) => (
                  <td key={c.key} className={cn('px-5 py-3 align-middle text-ink', c.className)}>
                    {c.cell(row)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {meta && onPageChange && <Pagination meta={meta} onPageChange={onPageChange} />}
    </div>
  );
}

export function Pagination({ meta, onPageChange }: { meta: PaginationMeta; onPageChange: (page: number) => void }) {
  if (meta.total === 0) return null;
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-[13px] text-ink-muted">
      <span className="tabular">
        Showing <strong className="text-ink">{meta.from}</strong>–<strong className="text-ink">{meta.to}</strong> of{' '}
        <strong className="text-ink">{meta.total}</strong>
      </span>
      <div className="flex items-center gap-1">
        <button
          type="button"
          className="rounded-lg p-1.5 hover:bg-surface-sunken disabled:opacity-40"
          disabled={meta.current_page <= 1}
          onClick={() => onPageChange(meta.current_page - 1)}
          aria-label="Previous page"
        >
          <ChevronLeft className="h-4 w-4" />
        </button>
        <span className="tabular px-2">
          Page {meta.current_page} / {meta.last_page}
        </span>
        <button
          type="button"
          className="rounded-lg p-1.5 hover:bg-surface-sunken disabled:opacity-40"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => onPageChange(meta.current_page + 1)}
          aria-label="Next page"
        >
          <ChevronRight className="h-4 w-4" />
        </button>
      </div>
    </div>
  );
}
