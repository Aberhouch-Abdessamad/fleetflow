import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Plus, Route } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useTrips } from '@/api/operations';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { DateFilter } from '@/components/ui/Form';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDateTime } from '@/lib/utils';
import { TripForm } from './TripForm';

const TABS = [
  { value: '', label: 'All' },
  { value: 'DRAFT', label: 'Drafts' },
  { value: 'SCHEDULED,REJECTED', label: 'To assign' },
  { value: 'ASSIGNED,ACCEPTED', label: 'Assigned' },
  { value: 'IN_PROGRESS,DELAYED', label: 'Under way' },
  { value: 'COMPLETED', label: 'Completed' },
  { value: 'CANCELLED,FAILED', label: 'Cancelled / failed' },
];

export default function TripsPage() {
  const canCreate = usePermission('trips.manage');
  const navigate = useNavigate();
  const list = useListState({ sort: '-planned_departure_at', filters: ['status', 'from', 'to'] });
  const query = useTrips(list.params);
  const [creating, setCreating] = useState(false);

  return (
    <>
      <PageHeader title="Trips" description="Every transport operation: planned, assigned, under way and closed."
        actions={canCreate && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Plan trip</Button>} />
      <Card>
        <div className="border-b border-line">
          <Tabs variant="underline" className="px-4" value={String(list.params.status ?? '')} onChange={(v) => list.setFilter('status', v)} items={TABS} />
          <div className="flex flex-wrap items-center gap-2 px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Reference, origin, destination…" />
            <DateFilter label="From" value={String(list.params.from ?? '')} onChange={(v) => list.setFilter('from', v)} />
            <DateFilter label="To" value={String(list.params.to ?? '')} onChange={(v) => list.setFilter('to', v)} />
          </div>
        </div>
        <DataTable
          columns={[
            { key: 'ref', header: 'Trip', sortKey: 'reference', cell: (t) => <div><div className="font-semibold">{t.reference}</div><div className="text-xs text-ink-faint">{t.orders_count ?? 0} order{t.orders_count === 1 ? '' : 's'} · {t.cargo_weight_kg.toLocaleString()} kg</div></div> },
            { key: 'route', header: 'Route', cell: (t) => <div className="max-w-xs"><div className="truncate">{t.destination_address}</div><div className="truncate text-xs text-ink-faint">from {t.origin_address}</div></div> },
            { key: 'dep', header: 'Departure', sortKey: 'planned_departure_at', cell: (t) => <span>{formatDateTime(t.planned_departure_at)}{t.is_late_start && <Badge tone="danger" className="ml-2">Late</Badge>}</span> },
            { key: 'driver', header: 'Driver / vehicle', cell: (t) => t.driver ? <div><div>{t.driver.full_name}</div><div className="text-xs text-ink-faint">{t.vehicle?.registration_number}</div></div> : <span className="text-ink-faint">Unassigned</span> },
            { key: 'status', header: 'Status', sortKey: 'status', cell: (t) => <DomainStatus status={t.status} /> },
          ]}
          rows={query.data?.data}
          rowKey={(t) => t.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(t) => navigate(`/app/trips/${t.id}`)}
          empty={<EmptyState icon={<Route className="h-5 w-5" />} title="No trips here" action={canCreate && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Plan trip</Button>} />}
        />
      </Card>
      {creating && <TripForm trip={null} onClose={() => setCreating(false)} onSaved={(t) => navigate(`/app/trips/${t.id}`)} />}
    </>
  );
}
