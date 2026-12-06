import { useMemo, useState } from 'react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { BarChart3, FileSpreadsheet, FileText, Printer } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { usePermission } from '@/auth/usePermission';
import { exportReport, useReport, type ReportFilters } from '@/api/reports';
import { branches } from '@/api/resources';
import { useDrivers, useVehicles } from '@/api/fleet';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/Form';
import { Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { useTab } from '@/lib/useTab';
import { cn, formatDate, formatDateTime, formatMoney, formatNumber } from '@/lib/utils';
import type { Report, ReportColumnType, ReportType } from '@/types/models';

const DESCRIPTIONS: Record<ReportType, string> = {
  fleet: 'Trips, distance, fuel and costs per vehicle.',
  drivers: 'Completed trips, punctuality, deliveries and incidents per driver.',
  trips: 'Every trip planned in the period with timing and delivery results.',
  financial: 'Approved and paid expenses with category and monthly breakdowns.',
};

function fmt(value: unknown, type: ReportColumnType, currency: string): string {
  if (value === null || value === undefined || value === '') return '—';
  switch (type) {
    case 'money': return formatMoney(Number(value), currency);
    case 'number': return formatNumber(Number(value), Number.isInteger(Number(value)) ? 0 : 2);
    case 'percent': return `${formatNumber(Number(value), 1)}%`;
    case 'date': return formatDate(String(value));
    case 'datetime': return formatDateTime(String(value));
    default: return String(value).replace(/_/g, ' ');
  }
}

const isNumeric = (t: ReportColumnType) => t === 'money' || t === 'number' || t === 'percent';

function ReportTable({ report }: { report: Report }) {
  const [sort, setSort] = useState<{ key: string; dir: 1 | -1 } | null>(null);
  const rows = useMemo(() => {
    if (!sort) return report.rows;
    return [...report.rows].sort((a, b) => {
      const x = a[sort.key];
      const y = b[sort.key];
      if (x === y) return 0;
      if (x === null || x === undefined) return 1;
      if (y === null || y === undefined) return -1;
      return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y))) * sort.dir;
    });
  }, [report.rows, sort]);

  if (!rows.length) return <EmptyState title="No data for this period" description="Try a wider date range or remove filters." />;

  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b border-line text-left text-xs font-medium text-ink-muted">
            {report.columns.map((c) => (
              <th key={c.key} className={cn('whitespace-nowrap px-4 py-3 font-semibold', isNumeric(c.type) && 'text-right')}>
                <button type="button" className="hover:text-ink" onClick={() => setSort((s) => (s?.key === c.key ? { key: c.key, dir: s.dir === 1 ? -1 : 1 } : { key: c.key, dir: isNumeric(c.type) ? -1 : 1 }))}>
                  {c.label}{sort?.key === c.key ? (sort.dir === 1 ? ' ↑' : ' ↓') : ''}
                </button>
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-line">
          {rows.map((r, i) => (
            <tr key={i} className="hover:bg-surface-muted">
              {report.columns.map((c) => <td key={c.key} className={cn('whitespace-nowrap px-4 py-2.5', isNumeric(c.type) && 'text-right tabular')}>{fmt(r[c.key], c.type, report.currency)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Breakdown({ title, data, currency }: { title: string; data: { label: string; value: number }[]; currency: string }) {
  if (!data.length) return null;
  return (
    <Card className="print-plain">
      <CardHeader title={title} />
      <div className="h-64 px-3 pb-4">
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={data} margin={{ left: 0, right: 8, top: 8 }}>
            <CartesianGrid vertical={false} stroke="var(--line)" />
            <XAxis dataKey="label" tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 11 }} interval={0} />
            <YAxis tickLine={false} axisLine={false} width={70} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} tickFormatter={(n: number) => formatNumber(n)} />
            <Tooltip cursor={{ fill: 'var(--surface-sunken)' }} formatter={(n) => formatMoney(Number(n), currency)} contentStyle={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 12, fontSize: 13 }} />
            <Bar dataKey="value" name="Amount" fill="var(--accent)" radius={[6, 6, 0, 0]} maxBarSize={44} />
          </BarChart>
        </ResponsiveContainer>
      </div>
    </Card>
  );
}

export default function ReportsPage() {
  const user = useCurrentUser();
  const canFinancial = usePermission('reports.financial');
  const canExport = usePermission('reports.export');
  const types = (['fleet', 'drivers', 'trips', ...(canFinancial ? ['financial'] : [])] as ReportType[]);
  const [type, setType] = useTab(types, 'fleet');
  const today = new Date();
  const [filters, setFilters] = useState<ReportFilters>({
    from: new Date(today.getTime() - 29 * 86_400_000).toISOString().slice(0, 10),
    to: today.toISOString().slice(0, 10), branch_id: '', vehicle_id: '', driver_id: '',
  });
  const report = useReport(type, filters);
  const branchList = branches.useList({ per_page: 100, sort: 'name' });
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const drivers = useDrivers({ per_page: 100, sort: 'full_name' });
  const toast = useToast();
  const [exporting, setExporting] = useState<'csv' | 'xlsx' | null>(null);
  const r = report.data;

  const doExport = async (format: 'csv' | 'xlsx') => {
    setExporting(format);
    try {
      await exportReport(type, filters, format);
    } catch (e) {
      toast.error(isApiError(e) ? e.message : 'Export failed');
    } finally {
      setExporting(null);
    }
  };

  const set = (k: keyof ReportFilters) => (e: { target: { value: string } }) => setFilters((f) => ({ ...f, [k]: e.target.value }));

  return (
    <>
      <div className="no-print">
        <PageHeader title="Reports" description="Operational and financial reports built from live company data."
          actions={<>
            <Button variant="secondary" icon={<Printer className="h-4 w-4" />} disabled={!r} onClick={() => window.print()}>Print / PDF</Button>
            {canExport && <>
              <Button variant="secondary" icon={<FileText className="h-4 w-4" />} loading={exporting === 'csv'} disabled={!r} onClick={() => void doExport('csv')}>CSV</Button>
              <Button icon={<FileSpreadsheet className="h-4 w-4" />} loading={exporting === 'xlsx'} disabled={!r} onClick={() => void doExport('xlsx')}>Excel</Button>
            </>}
          </>} />
        <Tabs variant="underline" className="mb-4" value={type} onChange={setType} items={types.map((t) => ({ value: t, label: t === 'drivers' ? 'Drivers' : t.charAt(0).toUpperCase() + t.slice(1) }))} />
        <Card className="mb-6">
          <div className="flex flex-wrap items-end gap-3 p-4">
            <Input containerClassName="w-44" label="From" type="date" value={filters.from} onChange={set('from')} />
            <Input containerClassName="w-44" label="To" type="date" value={filters.to} onChange={set('to')} />
            {type !== 'financial' && <Select containerClassName="w-48" label="Branch" placeholder="All branches" value={filters.branch_id ?? ''} onChange={set('branch_id')} options={(branchList.data?.data ?? []).map((b) => ({ value: b.id, label: b.name }))} />}
            {type !== 'drivers' && <Select containerClassName="w-48" label="Vehicle" placeholder="All vehicles" value={filters.vehicle_id ?? ''} onChange={set('vehicle_id')} options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))} />}
            {type !== 'fleet' && <Select containerClassName="w-52" label="Driver" placeholder="All drivers" value={filters.driver_id ?? ''} onChange={set('driver_id')} options={(drivers.data?.data ?? []).map((d) => ({ value: d.id, label: d.full_name }))} />}
            <p className="pb-2 text-sm text-ink-muted">{DESCRIPTIONS[type]}</p>
          </div>
        </Card>
      </div>

      {report.error ? <ErrorState error={report.error} onRetry={() => void report.refetch()} /> : !r ? <Card><CardSkeleton lines={8} /></Card> : (
        <div className={cn('space-y-6 transition-opacity', report.isFetching && 'opacity-60')}>
          <div className="print-only mb-2">
            <h1 className="text-xl font-semibold">{user.company?.name} — {r.title}</h1>
            <p className="text-sm">{formatDate(r.from)} – {formatDate(r.to)} · generated {formatDateTime(r.generated_at)} by {user.name}</p>
          </div>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            {r.summary.map((s) => (
              <div key={s.label} className="print-plain rounded-[var(--radius-card)] border border-line bg-surface p-4">
                <div className="text-xs font-medium text-ink-muted">{s.label}</div>
                <div className="mt-1 text-xl font-semibold">{fmt(s.value, s.type, r.currency)}</div>
              </div>
            ))}
          </div>
          {r.costs_hidden && <p className="no-print text-xs text-ink-faint">Cost columns are hidden: they need the financial reports permission.</p>}
          {r.breakdowns && (
            <div className="grid items-start gap-6 xl:grid-cols-2">
              <Breakdown title="By category" data={r.breakdowns.by_category} currency={r.currency} />
              <Breakdown title="By month" data={r.breakdowns.by_month} currency={r.currency} />
            </div>
          )}
          <Card className="print-plain">
            <CardHeader title={<span className="flex items-center gap-2"><BarChart3 className="no-print h-4 w-4 text-accent" />{r.title}</span>} description={`${r.rows.length} row${r.rows.length === 1 ? '' : 's'} · ${formatDate(r.from)} – ${formatDate(r.to)}`} />
            <ReportTable report={r} />
          </Card>
        </div>
      )}
    </>
  );
}
