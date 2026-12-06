import { useNavigate } from 'react-router';
import { FileWarning } from 'lucide-react';
import { useDocuments } from '@/api/fleet';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Select } from '@/components/ui/Form';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDate } from '@/lib/utils';

/** Company-wide document expiry monitor. */
export default function DocumentsPage() {
  const navigate = useNavigate();
  const list = useListState({ sort: 'expiry_date', filters: ['status', 'owner', 'expiring_within'] });
  const query = useDocuments(list.params);

  return (
    <>
      <PageHeader title="Document expiry" description="Every vehicle and driver document, soonest expiry first." breadcrumbs={[{ label: 'Vehicles', to: '/app/vehicles' }, { label: 'Documents' }]} />
      <Card>
        <div className="flex flex-wrap gap-2 border-b border-line px-4 py-3">
          <Select containerClassName="w-44" aria-label="Owner" placeholder="Vehicles & drivers" value={String(list.params.owner ?? '')} onChange={(e) => list.setFilter('owner', e.target.value)}
            options={[{ value: 'vehicle', label: 'Vehicles' }, { value: 'driver', label: 'Drivers' }]} />
          <Select containerClassName="w-48" aria-label="Status" placeholder="Any status" value={String(list.params.status ?? '')} onChange={(e) => list.setFilter('status', e.target.value)}
            options={['EXPIRED', 'EXPIRING_SOON', 'PENDING_VERIFICATION', 'REJECTED', 'VALID'].map((s) => ({ value: s, label: s.replace(/_/g, ' ').toLowerCase().replace(/^./, (c) => c.toUpperCase()) }))} />
          <Select containerClassName="w-48" aria-label="Expiring within" placeholder="Any expiry" value={String(list.params.expiring_within ?? '')} onChange={(e) => list.setFilter('expiring_within', e.target.value)}
            options={[{ value: '7', label: 'Within 7 days' }, { value: '30', label: 'Within 30 days' }, { value: '90', label: 'Within 90 days' }]} />
        </div>
        <DataTable
          columns={[
            { key: 'owner', header: 'Belongs to', cell: (d) => <span className="font-semibold">{d.owner?.name ?? '—'}</span> },
            { key: 'type', header: 'Document', sortKey: 'type', cell: (d) => d.title ?? d.type_label },
            { key: 'number', header: 'Number', cell: (d) => d.number ?? '—' },
            { key: 'expiry', header: 'Expiry', sortKey: 'expiry_date', cell: (d) => (
              <span className={d.days_until_expiry !== null && d.days_until_expiry < 0 ? 'font-semibold text-danger' : d.days_until_expiry !== null && d.days_until_expiry <= 30 ? 'font-semibold text-warning' : ''}>
                {formatDate(d.expiry_date)}
              </span>
            ) },
            { key: 'status', header: 'Status', sortKey: 'status', cell: (d) => <DomainStatus status={d.status} /> },
          ]}
          rows={query.data?.data}
          rowKey={(d) => d.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(d) => d.owner && navigate(`/app/${d.owner.type}s/${d.owner.id}?tab=documents`)}
          empty={<EmptyState icon={<FileWarning className="h-5 w-5" />} title="No documents match" />}
        />
      </Card>
    </>
  );
}
