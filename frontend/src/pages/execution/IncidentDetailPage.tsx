import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { CheckCircle2, Eye, Wrench } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useIncident, useIncidentAction } from '@/api/execution';
import { FleetMap, Marker, stopIcon } from '@/components/domain/FleetMap';
import { ProtectedImage } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DetailRow } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDateTime, humanize } from '@/lib/utils';
import { INCIDENT_TONES } from './IncidentsPage';

export default function IncidentDetailPage() {
  const id = Number(useParams().id);
  const { data: inc, error, isLoading, refetch } = useIncident(id);
  const canManage = usePermission(['trips.assign', 'vehicles.manage']);
  const action = useIncidentAction(id);
  const toast = useToast();
  const [resolving, setResolving] = useState(false);
  const [err, setErr] = useState<string>();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !inc) return <Card><CardSkeleton /></Card>;

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Incidents', to: '/app/incidents' }, { label: inc.reference }]}
        title={<span className="flex flex-wrap items-center gap-3">{inc.reference} <DomainStatus status={inc.status} tones={INCIDENT_TONES} /> <DomainStatus status={inc.severity} tones={INCIDENT_TONES} /></span>}
        description={`${humanize(inc.type.toLowerCase())} · ${formatDateTime(inc.occurred_at)}`}
        actions={canManage && <>
          {inc.status === 'OPEN' && <Button variant="secondary" icon={<Eye className="h-4 w-4" />} loading={action.isPending} onClick={() => action.mutate({ action: 'acknowledge' }, { onSuccess: () => toast.success('Acknowledged'), onError: (e) => toast.apiError(e) })}>Acknowledge</Button>}
          {inc.status !== 'RESOLVED' && <Button icon={<CheckCircle2 className="h-4 w-4" />} onClick={() => setResolving(true)}>Resolve</Button>}
        </>} />
      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <Card><CardHeader title="What happened" /><CardBody><p className="whitespace-pre-line text-sm">{inc.description}</p>
            {inc.photos && inc.photos.length > 0 && <div className="mt-4 flex flex-wrap gap-3">{inc.photos.map((p) => <ProtectedImage key={p.id} url={p.url} alt="Incident photo" className="h-32 w-44 rounded-xl border border-line" />)}</div>}
          </CardBody></Card>
          {inc.latitude !== null && inc.longitude !== null && (
            <FleetMap className="h-72" fit={[[inc.latitude, inc.longitude]]}><Marker position={[inc.latitude, inc.longitude]} icon={stopIcon('!')} /></FleetMap>
          )}
        </div>
        <Card className="h-fit"><CardHeader title="Details" /><CardBody className="py-1"><dl className="divide-y divide-line">
          <DetailRow label="Vehicle">{inc.vehicle ? <Link className="font-semibold hover:underline" to={`/app/vehicles/${inc.vehicle.id}`}>{inc.vehicle.registration_number}</Link> : '—'}</DetailRow>
          <DetailRow label="Trip">{inc.trip ? <Link className="hover:underline" to={`/app/trips/${inc.trip.id}`}>{inc.trip.reference}</Link> : '—'}</DetailRow>
          <DetailRow label="Driver">{inc.driver?.full_name ?? '—'}</DetailRow>
          <DetailRow label="Reported by">{inc.reported_by?.name ?? '—'}</DetailRow>
          {inc.maintenance_request_id && <DetailRow label="Maintenance"><Link to={`/maintenance/requests/${inc.maintenance_request_id}`} className="inline-flex items-center gap-1 text-accent hover:underline"><Wrench className="h-3.5 w-3.5" /> View request</Link></DetailRow>}
          {inc.handled_by && <DetailRow label="Handled by">{inc.handled_by.name}</DetailRow>}
          {inc.resolution_notes && <DetailRow label="Resolution">{inc.resolution_notes}</DetailRow>}
        </dl></CardBody></Card>
      </div>
      <ConfirmDialog open={resolving} onClose={() => setResolving(false)} title="Resolve incident?" description="Resolving a breakdown lets the vehicle return to service once any related maintenance is done."
        confirmLabel="Resolve" reason={{ label: 'Resolution', minLength: 3 }} loading={action.isPending} error={err}
        onConfirm={async (reason) => {
          try {
            await action.mutateAsync({ action: 'resolve', reason });
            toast.success('Incident resolved');
            setResolving(false);
          } catch (e) {
            setErr(isApiError(e) ? e.message : 'Failed');
          }
        }} />
    </>
  );
}
