import { useState } from 'react';
import { AlertTriangle, Plus } from 'lucide-react';
import { useMyIncidents } from '@/api/execution';
import { useMyTrips } from '@/api/operations';
import { IncidentForm } from '@/components/domain/IncidentForm';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { formatDateTime, humanize } from '@/lib/utils';

export default function DriverIncidentsPage() {
  const { data, isLoading } = useMyIncidents();
  const active = useMyTrips('active');
  const [reporting, setReporting] = useState(false);
  const trip = active.data?.data[0];

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-semibold">Incidents</h1>
        <Button variant="danger-soft" icon={<Plus className="h-4 w-4" />} onClick={() => setReporting(true)}>Report</Button>
      </div>
      {trip && <p className="text-sm text-ink-muted">New reports are linked to your active trip {trip.reference}.</p>}
      {isLoading ? <Card><CardSkeleton /></Card> : !data?.data.length ? <Card><EmptyState icon={<AlertTriangle className="h-5 w-5" />} title="No incidents reported" /></Card> : (
        <ul className="space-y-2">
          {data.data.map((i) => (
            <li key={i.id} className="rounded-xl border border-line bg-surface p-4">
              <div className="flex items-center justify-between gap-2"><span className="font-semibold">{i.reference} · {humanize(i.type.toLowerCase())}</span><DomainStatus status={i.status} tones={{ OPEN: 'danger', ACKNOWLEDGED: 'warning', RESOLVED: 'success' }} /></div>
              <p className="mt-1 text-sm">{i.description}</p>
              <div className="text-xs text-ink-faint">{formatDateTime(i.occurred_at)}{i.vehicle && ` · ${i.vehicle.registration_number}`}</div>
            </li>
          ))}
        </ul>
      )}
      {reporting && <IncidentForm {...(trip ? { tripId: trip.id } : {})} onClose={() => setReporting(false)} />}
    </div>
  );
}
