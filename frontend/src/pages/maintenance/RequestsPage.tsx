import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Plus, Wrench } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useMaintenanceRequests } from '@/api/maintenance';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Select } from '@/components/ui/Form';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDate, humanize } from '@/lib/utils';
import { MAINT_TONES, NewRequestModal, PRIORITIES, typeLabel } from './shared';

export default function RequestsPage() {
  const navigate = useNavigate();
  const canManage = usePermission('maintenance.manage');
  const list = useListState({ sort: '-created_at', filters: ['status', 'priority', 'source', 'vehicle_id'] });
  const query = useMaintenanceRequests(list.params);
  const [creating, setCreating] = useState(false);

  return (
    <>
      <PageHeader title="Maintenance requests" description="From drivers, inspections, incidents, preventive schedules and staff."
        actions={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New request</Button>} />
      <Card>
        <div className="border-b border-line">
          <Tabs variant="underline" className="px-4" value={String(list.params.status ?? '')} onChange={(s) => list.setFilter('status', s)} items={[
            { value: '', label: 'All' }, { value: 'REQUESTED', label: 'Requested' }, { value: 'APPROVED', label: 'Approved' },
            { value: 'IN_PROGRESS', label: 'In progress' }, { value: 'COMPLETED', label: 'Completed' },
          ]} />
          <div className="flex flex-wrap items-center gap-2 px-4 py-3">
          <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Reference or description" className="w-60" />
          <Select containerClassName="w-36" aria-label="Priority" placeholder="Any priority" value={String(list.params.priority ?? '')} onChange={(e) => list.setFilter('priority', e.target.value)} options={PRIORITIES} />
          <Select containerClassName="w-40" aria-label="Source" placeholder="Any source" value={String(list.params.source ?? '')} onChange={(e) => list.setFilter('source', e.target.value)}
            options={['MANUAL', 'DRIVER', 'INSPECTION', 'INCIDENT', 'SCHEDULE'].map((s) => ({ value: s, label: humanize(s.toLowerCase()) }))} />
          </div>
        </div>
        <DataTable
          columns={[
            { key: 'ref', header: 'Request', sortKey: 'reference', cell: (r) => <div><div className="font-semibold">{r.reference}</div><div className="line-clamp-1 max-w-xs text-xs text-ink-faint">{r.description}</div></div> },
            { key: 'veh', header: 'Vehicle', cell: (r) => r.vehicle?.registration_number ?? '—' },
            { key: 'type', header: 'Type', cell: (r) => typeLabel(r.maintenance_type) },
            { key: 'src', header: 'Source', cell: (r) => humanize(r.source.toLowerCase()) },
            { key: 'date', header: 'Planned', sortKey: 'scheduled_date', cell: (r) => formatDate(r.scheduled_date) },
            { key: 'prio', header: 'Priority', sortKey: 'priority', cell: (r) => <DomainStatus status={r.priority} tones={MAINT_TONES} /> },
            { key: 'status', header: 'Status', sortKey: 'status', cell: (r) => <DomainStatus status={r.status} tones={MAINT_TONES} /> },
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
          onRowClick={(r) => navigate(`/maintenance/requests/${r.id}`)}
          empty={<EmptyState icon={<Wrench className="h-5 w-5" />} title="No maintenance requests" />}
        />
      </Card>
      {creating && <NewRequestModal onClose={() => setCreating(false)} onSaved={(r) => navigate(`/maintenance/requests/${r.id}`)} />}
    </>
  );
}
