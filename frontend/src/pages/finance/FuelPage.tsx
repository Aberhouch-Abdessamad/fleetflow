import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { AlertTriangle, Fuel, Gauge, Plus, Receipt } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useFuelAnalytics, useFuelRecords } from '@/api/finance';
import { useVehicles } from '@/api/fleet';
import { FuelForm } from '@/components/domain/FuelForm';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Checkbox, Input, Select } from '@/components/ui/Form';
import { Tabs } from '@/components/ui/Misc';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { useTab } from '@/lib/useTab';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/utils';

export const FUEL_TONES = { PENDING: 'warning', APPROVED: 'success', REJECTED: 'danger' } as const;

const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString(undefined, { month: 'short', year: '2-digit' });

function Analytics() {
  const today = new Date();
  const [from, setFrom] = useState(new Date(today.getFullYear(), today.getMonth() - 5, 1).toISOString().slice(0, 10));
  const [to, setTo] = useState(today.toISOString().slice(0, 10));
  const { data, isLoading } = useFuelAnalytics({ from, to });
  const cur = data?.currency ?? 'USD';

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end gap-3">
        <Input containerClassName="w-44" label="From" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        <Input containerClassName="w-44" label="To" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        <p className="pb-2 text-xs text-ink-faint">Approved records only.</p>
      </div>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard tone="brand" label="Fuel cost" value={isLoading ? '…' : formatMoney(data?.totals.cost, cur)} icon={<Fuel className="h-5 w-5" />} hint={`${data?.totals.fills ?? 0} fills`} />
        <StatCard label="Litres" value={formatNumber(data?.totals.litres, 0)} icon={<Gauge className="h-5 w-5" />} hint={data?.totals.avg_unit_price ? `avg ${formatMoney(data.totals.avg_unit_price, cur)}/L` : undefined} />
        <StatCard label="Awaiting review" value={data?.totals.pending_review ?? 0} icon={<Receipt className="h-5 w-5" />} />
        <StatCard label="Flagged fills" value={data?.totals.flagged ?? 0} icon={<AlertTriangle className="h-5 w-5" />} hint="Approved fills that carried anomaly flags" />
      </div>
      <Card>
        <CardHeader title="Monthly fuel cost" />
        <div className="h-72 px-3 pb-4">
          {!data?.per_month.length ? <EmptyState title="No approved fuel in this period" /> : (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={data.per_month} margin={{ left: 0, right: 8, top: 8 }}>
                <CartesianGrid vertical={false} stroke="var(--line)" />
                <XAxis dataKey="month" tickFormatter={monthLabel} tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} />
                <YAxis tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} width={70} tickFormatter={(n: number) => formatNumber(n)} />
                <Tooltip cursor={{ fill: 'var(--surface-sunken)' }} labelFormatter={(m) => monthLabel(String(m))} formatter={(n, name) => (name === 'Cost' ? formatMoney(Number(n), cur) : `${formatNumber(Number(n), 1)} L`)}
                  contentStyle={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 12, fontSize: 13 }} />
                <Bar dataKey="cost" name="Cost" fill="var(--accent)" radius={[6, 6, 0, 0]} maxBarSize={44} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </div>
      </Card>
      <Card>
        <CardHeader title="By vehicle" description="Consumption is averaged over full-tank fills; cost per km uses the odometer span of the period's fills." />
        <DataTable
          columns={[
            { key: 'v', header: 'Vehicle', cell: (r) => <span className="font-semibold">{r.vehicle?.registration_number ?? '—'}<span className="block text-xs font-normal text-ink-faint">{r.vehicle?.name}</span></span> },
            { key: 'fills', header: 'Fills', cell: (r) => r.fills },
            { key: 'l', header: 'Litres', cell: (r) => formatNumber(r.litres, 1) },
            { key: 'c', header: 'Cost', cell: (r) => formatMoney(r.cost, cur) },
            { key: 'cons', header: 'L/100 km', cell: (r) => formatNumber(r.avg_consumption_l_100km, 1) },
            { key: 'cpk', header: 'Cost / km', cell: (r) => (r.cost_per_km !== null ? formatMoney(r.cost_per_km, cur) : '—') },
          ]}
          rows={data?.by_vehicle}
          rowKey={(r) => r.vehicle?.id ?? 0}
          loading={isLoading}
          empty={<EmptyState title="No data" />}
        />
      </Card>
    </div>
  );
}

export default function FuelPage() {
  const canView = usePermission(['fuel.view', 'fuel.review']);
  const canCreate = usePermission(['fuel.review', 'vehicles.manage']);
  const navigate = useNavigate();
  const [tab, setTab] = useTab(['records', 'analytics'] as const, 'records');
  const list = useListState({ sort: '-filled_at', filters: ['status', 'vehicle_id', 'flagged'] });
  const query = useFuelRecords(list.params, tab === 'records');
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const [creating, setCreating] = useState(false);

  return (
    <>
      <PageHeader title="Fuel" description="Fuel fills submitted by drivers and staff, with automatic anomaly checks."
        actions={canCreate && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Record fuel</Button>} />
      {canView && <Tabs variant="underline" className="mb-6" value={tab} onChange={setTab} items={[{ value: 'records', label: 'Records' }, { value: 'analytics', label: 'Analytics' }]} />}

      {tab === 'analytics' ? <Analytics /> : (
        <Card>
          <div className="border-b border-line">
            <Tabs variant="underline" className="px-4" value={String(list.params.status ?? '')} onChange={(s) => list.setFilter('status', s)} items={[{ value: '', label: 'All' }, { value: 'PENDING', label: 'Pending' }, { value: 'APPROVED', label: 'Approved' }, { value: 'REJECTED', label: 'Rejected' }]} />
            <div className="flex flex-wrap items-center gap-4 px-4 py-3">
              <Select containerClassName="w-48" aria-label="Vehicle" placeholder="All vehicles" value={String(list.params.vehicle_id ?? '')} onChange={(e) => list.setFilter('vehicle_id', e.target.value)}
                options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))} />
              <Checkbox label="Flagged only" checked={Boolean(list.params.flagged)} onChange={(e) => list.setFilter('flagged', e.target.checked ? '1' : '')} />
            </div>
          </div>
          <DataTable
            columns={[
              { key: 'ref', header: 'Record', sortKey: 'reference', cell: (r) => <div><div className="font-semibold">{r.reference}</div><div className="text-xs text-ink-faint">{r.submitted_by?.name}</div></div> },
              { key: 'veh', header: 'Vehicle', cell: (r) => r.vehicle?.registration_number ?? '—' },
              { key: 'qty', header: 'Litres', sortKey: 'quantity_l', cell: (r) => formatNumber(r.quantity_l, 2) },
              { key: 'cost', header: 'Total', sortKey: 'total_cost', cell: (r) => <span className="font-semibold">{formatMoney(r.total_cost, r.currency)}</span> },
              { key: 'cons', header: 'L/100 km', cell: (r) => formatNumber(r.consumption_l_100km, 1) },
              { key: 'when', header: 'Filled', sortKey: 'filled_at', cell: (r) => formatDateTime(r.filled_at) },
              { key: 'flags', header: 'Flags', cell: (r) => (r.anomalies.length ? <Badge tone="warning">{r.anomalies.length} flag{r.anomalies.length > 1 ? 's' : ''}</Badge> : <span className="text-ink-faint">—</span>) },
              { key: 'status', header: 'Status', sortKey: 'status', cell: (r) => <DomainStatus status={r.status} tones={FUEL_TONES} /> },
            ]}
            rows={query.data?.data}
            rowKey={(r) => r.id}
            loading={query.isLoading}
            fetching={query.isFetching}
            error={query.error}
            sort={String(list.params.sort ?? '')}
            onSortChange={list.setSort}
            meta={query.data?.meta}
            onPageChange={list.setPage}
            onRowClick={(r) => navigate(`/app/fuel/${r.id}`)}
            empty={<EmptyState icon={<Fuel className="h-5 w-5" />} title="No fuel records" />}
          />
        </Card>
      )}
      {creating && <FuelForm onClose={() => setCreating(false)} onSaved={(r) => navigate(`/app/fuel/${r.id}`)} />}
    </>
  );
}
