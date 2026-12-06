import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { FileWarning, Plus, Truck } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useFleetOptions, useVehicleSummary, useVehicles } from '@/api/fleet';
import { branches } from '@/api/resources';
import { ProtectedImage } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Select } from '@/components/ui/Form';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDate, humanize } from '@/lib/utils';
import type { Vehicle } from '@/types/models';
import { VehicleForm } from './VehicleForm';

function ExpiryCell({ date }: { date: string | null | undefined }) {
  if (!date) return <span className="text-ink-faint">—</span>;
  const days = Math.round((new Date(date).getTime() - Date.now()) / 86_400_000);
  return <span className={days < 0 ? 'font-semibold text-danger' : days <= 30 ? 'font-semibold text-warning' : 'text-ink-muted'}>{formatDate(date)}</span>;
}

export default function VehiclesPage() {
  const canManage = usePermission('vehicles.manage');
  const navigate = useNavigate();
  const list = useListState({ sort: 'registration_number', filters: ['status', 'vehicle_category_id', 'branch_id'] });
  const query = useVehicles(list.params);
  const summary = useVehicleSummary();
  const options = useFleetOptions();
  const branchList = branches.useList({ per_page: 100, sort: 'name' });
  const [creating, setCreating] = useState(false);

  const columns: Column<Vehicle>[] = [
    {
      key: 'vehicle',
      header: 'Vehicle',
      sortKey: 'registration_number',
      cell: (v) => (
        <div className="flex items-center gap-3">
          {v.photo ? <ProtectedImage url={v.photo.url} alt="" className="h-10 w-14 rounded-lg" /> : <span className="flex h-10 w-14 items-center justify-center rounded-lg bg-surface-sunken"><Truck className="h-5 w-5 text-ink-faint" /></span>}
          <div className="min-w-0">
            <div className="font-semibold tracking-wide">{v.registration_number}</div>
            <div className="truncate text-xs text-ink-faint">{v.name} · {v.brand} {v.model}</div>
          </div>
        </div>
      ),
    },
    { key: 'category', header: 'Category', cell: (v) => v.category?.name ?? '—' },
    { key: 'mileage', header: 'Mileage', sortKey: 'current_mileage', cell: (v) => <span className="tabular">{v.current_mileage.toLocaleString()} km</span> },
    { key: 'capacity', header: 'Capacity', cell: (v) => <span className="tabular text-ink-muted">{v.capacity_kg.toLocaleString()} kg</span> },
    { key: 'insurance', header: 'Insurance', cell: (v) => <ExpiryCell date={v.insurance_expiry} /> },
    { key: 'inspection', header: 'Tech. inspection', cell: (v) => <ExpiryCell date={v.technical_inspection_expiry} /> },
    { key: 'status', header: 'Status', sortKey: 'status', cell: (v) => <DomainStatus status={v.status} /> },
  ];

  const s = summary.data;
  const statuses = ['AVAILABLE', 'ASSIGNED', 'ON_TRIP', 'MAINTENANCE', 'OUT_OF_SERVICE', 'INACTIVE'] as const;

  return (
    <>
      <PageHeader
        title="Vehicles"
        description="Your fleet, its documents, mileage and availability."
        actions={
          <>
            <Link to="/app/documents"><Button variant="secondary" icon={<FileWarning className="h-4 w-4" />}>Document expiry</Button></Link>
            {canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Add vehicle</Button>}
          </>
        }
      />
      <Card>
        <div className="border-b border-line">
          <Tabs
            variant="underline"
            className="px-4"
            value={String(list.params.status ?? '')}
            onChange={(v) => list.setFilter('status', v)}
            items={[
              { value: '', label: 'All', count: s ? Object.values(s).reduce((a, b) => a + b, 0) : undefined },
              ...statuses.map((st) => ({ value: st, label: humanize(st.toLowerCase()), count: s?.[st] })),
            ]}
          />
          <div className="flex flex-wrap items-center gap-2 px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Plate, name, brand, VIN…" />
            <Select
              containerClassName="w-48"
              aria-label="Category"
              placeholder="All categories"
              options={(options.data?.vehicle_categories ?? []).map((c) => ({ value: c.id, label: c.name }))}
              value={String(list.params.vehicle_category_id ?? '')}
              onChange={(e) => list.setFilter('vehicle_category_id', e.target.value)}
            />
            <Select
              containerClassName="w-44"
              aria-label="Branch"
              placeholder="All branches"
              options={(branchList.data?.data ?? []).map((b) => ({ value: b.id, label: b.name }))}
              value={String(list.params.branch_id ?? '')}
              onChange={(e) => list.setFilter('branch_id', e.target.value)}
            />
          </div>
        </div>
        <DataTable
          columns={columns}
          rows={query.data?.data}
          rowKey={(v) => v.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          onRetry={() => void query.refetch()}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(v) => navigate(`/app/vehicles/${v.id}`)}
          empty={
            <EmptyState
              icon={<Truck className="h-5 w-5" />}
              title="No vehicles found"
              description="Add your first vehicle, upload its documents and activate it."
              action={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Add vehicle</Button>}
            />
          }
        />
      </Card>
      {creating && <VehicleForm vehicle={null} onClose={() => setCreating(false)} onSaved={(v) => navigate(`/app/vehicles/${v.id}`)} />}
    </>
  );
}
