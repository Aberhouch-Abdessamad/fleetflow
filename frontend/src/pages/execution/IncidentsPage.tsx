import { useState } from 'react';
import { useNavigate } from 'react-router';
import { AlertTriangle, Plus } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useIncidents } from '@/api/execution';
import { IncidentForm } from '@/components/domain/IncidentForm';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDateTime, humanize } from '@/lib/utils';

export const INCIDENT_TONES = { OPEN: 'danger', ACKNOWLEDGED: 'warning', RESOLVED: 'success', LOW: 'neutral', MEDIUM: 'warning', HIGH: 'danger', CRITICAL: 'danger' } as const;

export default function IncidentsPage() {
  const canReport = usePermission(['vehicles.manage', 'trips.manage']);
  const navigate = useNavigate();
  const list = useListState({ sort: '-occurred_at', filters: ['status'] });
  const query = useIncidents(list.params);
  const [reporting, setReporting] = useState(false);

  return (
    <>
      <PageHeader title="Incidents" description="Accidents, breakdowns, damage and other events reported by drivers and staff."
        actions={canReport && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setReporting(true)}>Report incident</Button>} />
      <Card>
        <div>
          <Tabs variant="underline" className="px-4" value={String(list.params.status ?? '')} onChange={(v) => list.setFilter('status', v)} items={[{ value: '', label: 'All' }, { value: 'OPEN', label: 'Open' }, { value: 'ACKNOWLEDGED', label: 'Acknowledged' }, { value: 'RESOLVED', label: 'Resolved' }]} />
        </div>
        <DataTable
          columns={[
            { key: 'ref', header: 'Incident', cell: (i) => <div><div className="font-semibold">{i.reference}</div><div className="text-xs text-ink-faint">{humanize(i.type.toLowerCase())}</div></div> },
            { key: 'desc', header: 'Description', cell: (i) => <span className="line-clamp-1 max-w-sm text-ink-muted">{i.description}</span> },
            { key: 'vehicle', header: 'Vehicle / trip', cell: (i) => <span>{i.vehicle?.registration_number ?? '—'}{i.trip && <span className="block text-xs text-ink-faint">{i.trip.reference}</span>}</span> },
            { key: 'when', header: 'Occurred', sortKey: 'occurred_at', cell: (i) => formatDateTime(i.occurred_at) },
            { key: 'severity', header: 'Severity', sortKey: 'severity', cell: (i) => <DomainStatus status={i.severity} tones={INCIDENT_TONES} /> },
            { key: 'status', header: 'Status', sortKey: 'status', cell: (i) => <DomainStatus status={i.status} tones={INCIDENT_TONES} /> },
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
          onRowClick={(i) => navigate(`/app/incidents/${i.id}`)}
          empty={<EmptyState icon={<AlertTriangle className="h-5 w-5" />} title="No incidents" />}
        />
      </Card>
      {reporting && <IncidentForm onClose={() => setReporting(false)} />}
    </>
  );
}
