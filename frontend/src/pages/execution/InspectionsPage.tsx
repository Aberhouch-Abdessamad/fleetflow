import { useState } from 'react';
import { useNavigate } from 'react-router';
import { ClipboardCheck, Plus } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useInspections } from '@/api/execution';
import { useVehicles } from '@/api/fleet';
import { InspectionChecklist } from '@/components/domain/InspectionChecklist';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Select } from '@/components/ui/Form';
import { Tabs } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDateTime, humanize } from '@/lib/utils';
import { InspectionTemplatesPanel } from './InspectionTemplatesPanel';

export default function InspectionsPage() {
  const canManage = usePermission('inspections.manage');
  const navigate = useNavigate();
  const [view, setView] = useState<'list' | 'templates'>('list');
  const list = useListState({ sort: '-created_at', filters: ['status', 'type', 'vehicle_id'] });
  const query = useInspections(list.params);
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const [routine, setRoutine] = useState(false);
  const [vehicleId, setVehicleId] = useState('');

  return (
    <>
      <PageHeader title="Inspections" description="Pre-trip, post-trip and routine vehicle checks. Critical failures take vehicles out of service automatically."
        actions={canManage && view === 'list' && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setRoutine(true)}>Routine inspection</Button>} />
      <Tabs variant="underline" className="mb-6" value={view} onChange={setView} items={[{ value: 'list', label: 'Inspections' }, { value: 'templates', label: 'Checklists' }]} />

      {view === 'templates' ? <InspectionTemplatesPanel canManage={canManage} /> : (
        <Card>
          <div className="flex flex-wrap gap-2 border-b border-line px-4 py-3">
            <Select containerClassName="w-44" aria-label="Status" placeholder="Any status" value={String(list.params.status ?? '')} onChange={(e) => list.setFilter('status', e.target.value)}
              options={['NEEDS_REVIEW', 'FAILED', 'PASSED', 'REVIEWED'].map((s) => ({ value: s, label: humanize(s.toLowerCase()) }))} />
            <Select containerClassName="w-40" aria-label="Type" placeholder="Any type" value={String(list.params.type ?? '')} onChange={(e) => list.setFilter('type', e.target.value)}
              options={['PRE_TRIP', 'POST_TRIP', 'ROUTINE'].map((s) => ({ value: s, label: humanize(s.toLowerCase()) }))} />
            <Select containerClassName="w-48" aria-label="Vehicle" placeholder="All vehicles" value={String(list.params.vehicle_id ?? '')} onChange={(e) => list.setFilter('vehicle_id', e.target.value)}
              options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))} />
          </div>
          <DataTable
            columns={[
              { key: 'ref', header: 'Inspection', sortKey: 'reference', cell: (i) => <div><div className="font-semibold">{i.reference}</div><div className="text-xs text-ink-faint">{humanize(i.type.toLowerCase())}{i.trip && ` · ${i.trip.reference}`}</div></div> },
              { key: 'vehicle', header: 'Vehicle', cell: (i) => i.vehicle?.registration_number ?? '—' },
              { key: 'by', header: 'Performed by', cell: (i) => i.performed_by?.name ?? '—' },
              { key: 'fails', header: 'Failed items', cell: (i) => <span className={i.failed_count ? 'font-semibold text-danger' : 'text-ink-faint'}>{i.failed_count ?? 0}</span> },
              { key: 'date', header: 'Date', sortKey: 'created_at', cell: (i) => formatDateTime(i.created_at) },
              { key: 'status', header: 'Result', sortKey: 'status', cell: (i) => <DomainStatus status={i.status} tones={{ PASSED: 'success', NEEDS_REVIEW: 'warning', FAILED: 'danger', REVIEWED: 'info' }} /> },
            ]}
            rows={query.data?.data}
            rowKey={(i) => i.id}
            loading={query.isLoading}
            fetching={query.isFetching}
            error={query.error}
            sort={String(list.params.sort ?? '')}
            onSortChange={list.setSort}
            meta={query.data?.meta}
            onPageChange={list.setPage}
            onRowClick={(i) => navigate(`/app/inspections/${i.id}`)}
            empty={<EmptyState icon={<ClipboardCheck className="h-5 w-5" />} title="No inspections yet" />}
          />
        </Card>
      )}

      {routine && (
        <Modal open onClose={() => { setRoutine(false); setVehicleId(''); }} title="Routine inspection" size="lg">
          <div className="space-y-4">
            <Select label="Vehicle" placeholder="Select…" value={vehicleId} onChange={(e) => setVehicleId(e.target.value)}
              options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: `${v.registration_number} · ${v.name}` }))} />
            {vehicleId && (
              <InspectionChecklist key={vehicleId} type="ROUTINE" vehicleId={Number(vehicleId)} askOdometer
                onDone={(i) => { setRoutine(false); setVehicleId(''); navigate(`/app/inspections/${i.id}`); }} />
            )}
          </div>
        </Modal>
      )}
    </>
  );
}
