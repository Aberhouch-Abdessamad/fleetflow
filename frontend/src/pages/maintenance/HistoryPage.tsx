import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { History, Wallet, Wrench } from 'lucide-react';
import { useMaintenanceCosts, useMaintenanceRecords } from '@/api/maintenance';
import { useVehicles } from '@/api/fleet';
import { Card, CardHeader } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Input, Select } from '@/components/ui/Form';
import { Tabs } from '@/components/ui/Misc';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { useTab } from '@/lib/useTab';
import { formatDate, formatMoney, formatNumber } from '@/lib/utils';
import { MAINTENANCE_TYPES } from '@/types/models';
import { typeLabel } from './shared';

const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString(undefined, { month: 'short', year: '2-digit' });

function Costs() {
  const today = new Date();
  const [from, setFrom] = useState(new Date(today.getFullYear(), today.getMonth() - 11, 1).toISOString().slice(0, 10));
  const [to, setTo] = useState(today.toISOString().slice(0, 10));
  const [vehicleId, setVehicleId] = useState('');
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const { data, isLoading } = useMaintenanceCosts({ from, to, vehicle_id: vehicleId });
  const cur = data?.currency ?? 'USD';

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end gap-3">
        <Input containerClassName="w-44" label="From" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        <Input containerClassName="w-44" label="To" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        <Select containerClassName="w-52" label="Vehicle" placeholder="All vehicles" value={vehicleId} onChange={(e) => setVehicleId(e.target.value)} options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))} />
      </div>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard tone="brand" label="Total cost" value={isLoading ? '…' : formatMoney(data?.totals.total, cur)} icon={<Wallet className="h-5 w-5" />} hint={`${data?.totals.jobs ?? 0} jobs`} />
        <StatCard label="Labour" value={formatMoney(data?.totals.labor, cur)} />
        <StatCard label="Parts" value={formatMoney(data?.totals.parts, cur)} />
        <StatCard label="Average per job" value={data && data.totals.jobs ? formatMoney(data.totals.total / data.totals.jobs, cur) : '—'} icon={<Wrench className="h-5 w-5" />} />
      </div>
      <Card>
        <CardHeader title="Cost per month" />
        <div className="h-72 px-3 pb-4">
          {!data?.per_month.length ? <EmptyState title="No completed maintenance in this period" /> : (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={data.per_month} margin={{ left: 0, right: 8, top: 8 }}>
                <CartesianGrid vertical={false} stroke="var(--line)" />
                <XAxis dataKey="month" tickFormatter={monthLabel} tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} />
                <YAxis tickLine={false} axisLine={false} width={70} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} tickFormatter={(n: number) => formatNumber(n)} />
                <Tooltip cursor={{ fill: 'var(--surface-sunken)' }} labelFormatter={(m) => monthLabel(String(m))} formatter={(n) => formatMoney(Number(n), cur)} contentStyle={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 12, fontSize: 13 }} />
                <Bar dataKey="total" name="Cost" fill="var(--brand)" radius={[6, 6, 0, 0]} maxBarSize={44} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </div>
      </Card>
      <div className="grid items-start gap-6 xl:grid-cols-2">
        <Card>
          <CardHeader title="By vehicle" />
          <DataTable columns={[
            { key: 'v', header: 'Vehicle', cell: (r) => r.vehicle?.registration_number ?? '—' },
            { key: 'j', header: 'Jobs', cell: (r) => r.jobs },
            { key: 't', header: 'Total', cell: (r) => <span className="font-semibold">{formatMoney(r.total, cur)}</span> },
          ]} rows={data?.by_vehicle} rowKey={(r) => r.vehicle?.id ?? 0} loading={isLoading} empty={<EmptyState title="No data" />} />
        </Card>
        <Card>
          <CardHeader title="By type" />
          <DataTable columns={[
            { key: 't', header: 'Type', cell: (r) => typeLabel(r.maintenance_type) },
            { key: 'j', header: 'Jobs', cell: (r) => r.jobs },
            { key: 'c', header: 'Total', cell: (r) => <span className="font-semibold">{formatMoney(r.total, cur)}</span> },
          ]} rows={data?.by_type} rowKey={(r) => r.maintenance_type} loading={isLoading} empty={<EmptyState title="No data" />} />
        </Card>
      </div>
    </div>
  );
}

export default function HistoryPage() {
  const navigate = useNavigate();
  const [tab, setTab] = useTab(['history', 'costs'] as const, 'history');
  const list = useListState({ sort: '-performed_on', filters: ['vehicle_id', 'maintenance_type'] });
  const query = useMaintenanceRecords(list.params);
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });

  return (
    <>
      <PageHeader title="Maintenance history" description="Completed work with costs, parts and invoices." />
      <Tabs variant="underline" className="mb-6" value={tab} onChange={setTab} items={[{ value: 'history', label: 'History' }, { value: 'costs', label: 'Cost report' }]} />
      {tab === 'costs' ? <Costs /> : (
        <Card>
          <div className="flex flex-wrap gap-2 border-b border-line px-4 py-3">
            <Select containerClassName="w-52" aria-label="Vehicle" placeholder="All vehicles" value={String(list.params.vehicle_id ?? '')} onChange={(e) => list.setFilter('vehicle_id', e.target.value)} options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))} />
            <Select containerClassName="w-52" aria-label="Type" placeholder="All types" value={String(list.params.maintenance_type ?? '')} onChange={(e) => list.setFilter('maintenance_type', e.target.value)} options={MAINTENANCE_TYPES} />
          </div>
          <DataTable
            columns={[
              { key: 'date', header: 'Date', sortKey: 'performed_on', cell: (r) => formatDate(r.performed_on) },
              { key: 'veh', header: 'Vehicle', cell: (r) => <span className="font-semibold">{r.vehicle?.registration_number}</span> },
              { key: 'type', header: 'Work', cell: (r) => <div><div>{typeLabel(r.maintenance_type)}</div><div className="line-clamp-1 max-w-xs text-xs text-ink-faint">{r.description}</div></div> },
              { key: 'odo', header: 'Odometer', sortKey: 'odometer', cell: (r) => `${formatNumber(r.odometer)} km` },
              { key: 'ws', header: 'Workshop', cell: (r) => r.workshop?.name ?? r.mechanic ?? '—' },
              { key: 'cost', header: 'Cost', sortKey: 'total_cost', cell: (r) => <span className="font-semibold">{formatMoney(r.total_cost, r.currency)}</span> },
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
            onRowClick={(r) => r.request && navigate(`/maintenance/requests/${r.request.id}`)}
            empty={<EmptyState icon={<History className="h-5 w-5" />} title="No completed maintenance yet" />}
          />
        </Card>
      )}
    </>
  );
}
