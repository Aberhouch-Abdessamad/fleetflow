import { useNavigate } from 'react-router';
import { Truck } from 'lucide-react';
import { useVehicles } from '@/api/fleet';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatNumber } from '@/lib/utils';

export default function MaintenanceVehiclesPage() {
  const navigate = useNavigate();
  const list = useListState({ sort: 'registration_number', filters: ['view'] });
  const view = String(list.params.view || 'MAINTENANCE');
  const { view: _view, ...rest } = list.params;
  void _view;
  const query = useVehicles({ ...rest, status: view === 'ALL' ? '' : view });

  return (
    <>
      <PageHeader title="Vehicles" description="Vehicles in the workshop, out of service, or the whole fleet." />
      <Card>
        <div className="border-b border-line">
          <Tabs variant="underline" className="px-4" value={view} onChange={(s) => list.setFilter('view', s)} items={[{ value: 'MAINTENANCE', label: 'In maintenance' }, { value: 'OUT_OF_SERVICE', label: 'Out of service' }, { value: 'ALL', label: 'All vehicles' }]} />
          <div className="px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Registration or name" className="w-60" />
          </div>
        </div>
        <DataTable
          columns={[
            { key: 'reg', header: 'Vehicle', sortKey: 'registration_number', cell: (v) => <div><div className="font-semibold">{v.registration_number}</div><div className="text-xs text-ink-faint">{v.name}</div></div> },
            { key: 'cat', header: 'Category', cell: (v) => v.category?.name ?? '—' },
            { key: 'km', header: 'Mileage', sortKey: 'current_mileage', cell: (v) => `${formatNumber(v.current_mileage)} km` },
            { key: 'st', header: 'Status', cell: (v) => <DomainStatus status={v.status} /> },
          ]}
          rows={query.data?.data}
          rowKey={(v) => v.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(v) => navigate(`/app/vehicles/${v.id}`)}
          empty={<EmptyState icon={<Truck className="h-5 w-5" />} title="No vehicles here" />}
        />
      </Card>
    </>
  );
}
