import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Package, Plus } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useOrderSummary, useOrders } from '@/api/operations';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { DateFilter, Select } from '@/components/ui/Form';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDate } from '@/lib/utils';
import { OrderForm } from './OrderForm';

const TABS = [
  { value: '', label: 'All' },
  { value: 'PENDING', label: 'Pending' },
  { value: 'CONFIRMED', label: 'To plan' },
  { value: 'ASSIGNED', label: 'Planned' },
  { value: 'PICKED_UP,IN_TRANSIT,OUT_FOR_DELIVERY', label: 'In transit' },
  { value: 'DELIVERED', label: 'Delivered' },
  { value: 'FAILED,RETURNED', label: 'Failed / returned' },
];

export default function OrdersPage() {
  const canManage = usePermission('orders.manage');
  const navigate = useNavigate();
  const list = useListState({ sort: '-created_at', filters: ['status', 'priority', 'from', 'to'] });
  const query = useOrders(list.params);
  const summary = useOrderSummary();
  const [creating, setCreating] = useState(false);
  const count = (v: string) => (summary.data ? v.split(',').reduce((s, k) => s + (k ? summary.data[k] ?? 0 : 0), 0) : undefined);

  return (
    <>
      <PageHeader title="Orders & Deliveries" description="Customer requests to move goods, from intake to proof of delivery."
        actions={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New order</Button>} />
      <Card>
        <div className="border-b border-line">
          <Tabs variant="underline" className="px-4" value={String(list.params.status ?? '')} onChange={(v) => list.setFilter('status', v)}
            items={TABS.map((t) => ({ ...t, count: t.value ? count(t.value) : undefined }))} />
          <div className="flex flex-wrap items-center gap-2 px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Reference, address…" />
            <Select containerClassName="w-36" aria-label="Priority" placeholder="Any priority" value={String(list.params.priority ?? '')} onChange={(e) => list.setFilter('priority', e.target.value)}
              options={['URGENT', 'HIGH', 'NORMAL', 'LOW'].map((p) => ({ value: p, label: p.charAt(0) + p.slice(1).toLowerCase() }))} />
            <DateFilter label="From" value={String(list.params.from ?? '')} onChange={(v) => list.setFilter('from', v)} />
            <DateFilter label="To" value={String(list.params.to ?? '')} onChange={(v) => list.setFilter('to', v)} />
          </div>
        </div>
        <DataTable
          columns={[
            { key: 'ref', header: 'Order', sortKey: 'reference', cell: (o) => <div><div className="flex items-center gap-2 font-semibold">{o.reference}{o.source === 'PORTAL' && <Badge tone="brand">Portal</Badge>}</div><div className="text-xs text-ink-faint">{o.customer?.name}</div></div> },
            { key: 'to', header: 'Deliver to', cell: (o) => <span className="line-clamp-1 max-w-xs text-ink-muted">{o.delivery_address}</span> },
            { key: 'weight', header: 'Weight', sortKey: 'cargo_weight_kg', cell: (o) => <span className="tabular">{o.cargo_weight_kg.toLocaleString()} kg</span> },
            { key: 'date', header: 'Requested', sortKey: 'requested_delivery_date', cell: (o) => formatDate(o.requested_delivery_date) },
            { key: 'priority', header: 'Priority', sortKey: 'priority', cell: (o) => <DomainStatus status={o.priority} /> },
            { key: 'status', header: 'Status', sortKey: 'status', cell: (o) => <DomainStatus status={o.status} /> },
          ]}
          rows={query.data?.data}
          rowKey={(o) => o.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(o) => navigate(`/app/orders/${o.id}`)}
          empty={<EmptyState icon={<Package className="h-5 w-5" />} title="No orders here" action={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New order</Button>} />}
        />
      </Card>
      {creating && <OrderForm order={null} onClose={() => setCreating(false)} onSaved={(o) => navigate(`/app/orders/${o.id}`)} />}
    </>
  );
}
