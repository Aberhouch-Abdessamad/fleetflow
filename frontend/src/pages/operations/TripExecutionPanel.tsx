import { useEffect, useState } from 'react';
import { Link } from 'react-router';
import { AlertTriangle, ClipboardCheck, PlayCircle, XOctagon } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useDemoStep, useTrackingAlerts, useTripTrail } from '@/api/execution';
import { useCompanySettings } from '@/api/company';
import { useTripAction } from '@/api/operations';
import { FleetMap, Marker, Polyline, stopIcon, vehicleIcon } from '@/components/domain/FleetMap';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { timeAgo } from '@/lib/utils';
import type { Trip } from '@/types/models';

/** Progress, live map and execution controls for running/finished trips. */
export function TripExecutionPanel({ trip }: { trip: Trip }) {
  const canTrack = usePermission('tracking.view');
  const canCancel = usePermission('trips.cancel');
  const canManage = usePermission('trips.manage');
  const started = trip.actual_departure_at !== null;
  const running = trip.status === 'IN_PROGRESS' || trip.status === 'DELAYED';
  const trail = useTripTrail(canTrack && started ? trip.id : null, running ? 20_000 : false);
  const alerts = useTrackingAlerts({ trip_id: trip.id }, running ? 30_000 : false);
  const settings = useCompanySettings();
  const demo = useDemoStep(trip.id);
  const fail = useTripAction(trip.id);
  const toast = useToast();
  const [simulating, setSimulating] = useState(false);
  const [failing, setFailing] = useState(false);
  const [err, setErr] = useState<string>();

  const demoEnabled = settings.data?.tracking.demo_mode && canManage && running;

  useEffect(() => {
    if (!simulating) return;
    const t = window.setInterval(() => demo.mutate(undefined, { onError: (e) => { toast.apiError(e); setSimulating(false); } }), 10_000);
    demo.mutate();
    return () => window.clearInterval(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [simulating]);

  if (!started && !trip.pre_trip_inspection) return null;

  const deliveries = trip.deliveries ?? [];
  const done = deliveries.filter((d) => d.status !== 'PENDING').length;
  const points = trail.data?.points ?? [];
  const last = points[points.length - 1];
  const stops = (trip.stops ?? []).filter((s) => s.latitude !== null && s.longitude !== null);

  return (
    <Card>
      <CardHeader title="Execution"
        actions={<>
          {demoEnabled && <Button size="sm" variant={simulating ? 'accent' : 'secondary'} icon={<PlayCircle className="h-4 w-4" />} onClick={() => setSimulating((s) => !s)}>{simulating ? 'Stop demo simulation' : 'Simulate movement (demo)'}</Button>}
          {running && canCancel && <Button size="sm" variant="danger-soft" icon={<XOctagon className="h-4 w-4" />} onClick={() => setFailing(true)}>Abort trip</Button>}
        </>} />
      <CardBody className="space-y-4">
        <div className="flex flex-wrap items-center gap-4 text-sm">
          <span className="inline-flex items-center gap-2"><ClipboardCheck className="h-4 w-4 text-ink-faint" /> Pre-trip: {trip.pre_trip_inspection ? <Link to={`/app/inspections/${trip.pre_trip_inspection.id}`}><DomainStatus status={trip.pre_trip_inspection.status} /></Link> : <span className="text-ink-faint">pending</span>}</span>
          <span className="inline-flex items-center gap-2">Post-trip: {trip.post_trip_inspection ? <Link to={`/app/inspections/${trip.post_trip_inspection.id}`}><DomainStatus status={trip.post_trip_inspection.status} /></Link> : <span className="text-ink-faint">pending</span>}</span>
          {deliveries.length > 0 && (
            <span className="ml-auto flex min-w-48 items-center gap-2">
              <span className="h-2 flex-1 overflow-hidden rounded-full bg-surface-sunken"><span className="block h-full rounded-full bg-success" style={{ width: `${(done / deliveries.length) * 100}%` }} /></span>
              <span className="tabular text-xs text-ink-muted">{done}/{deliveries.length} deliveries</span>
            </span>
          )}
        </div>

        {canTrack && started && (
          <>
            {trail.data?.has_demo_points && <p className="rounded-lg border border-dashed border-warning/50 bg-warning-soft px-3 py-1.5 text-xs text-warning">Includes simulated demonstration positions. Not real vehicle data.</p>}
            <FleetMap className="h-80" fit={[...points.map((p) => [p[0], p[1]] as [number, number]), ...stops.map((s) => [s.latitude as number, s.longitude as number] as [number, number]), ...(trail.data?.planned_route ?? [])]}>
              {(trail.data?.planned_route.length ?? 0) > 1 && <Polyline positions={trail.data!.planned_route} pathOptions={{ color: '#9ca3af', dashArray: '6 8', weight: 3 }} />}
              {points.length > 1 && <Polyline positions={points.map((p) => [p[0], p[1]] as [number, number])} pathOptions={{ color: trail.data?.has_demo_points ? '#d97706' : '#15803d', weight: 4 }} />}
              {stops.map((s) => <Marker key={s.id} position={[s.latitude as number, s.longitude as number]} icon={stopIcon(s.sequence, s.status === 'COMPLETED')} />)}
              {last && <Marker position={[last[0], last[1]]} icon={vehicleIcon(trip.vehicle?.registration_number ?? '', { demo: last[4] })} />}
            </FleetMap>
            <p className="text-xs text-ink-faint">{last ? `Last position ${timeAgo(last[3])}${last[2] !== null ? ` · ${Math.round(last[2])} km/h` : ''}` : 'No position shared yet. Positions come from the driver’s device when they enable location sharing.'}</p>
          </>
        )}

        {(alerts.data?.data.length ?? 0) > 0 && (
          <div>
            <h3 className="mb-2 text-[13px] font-semibold">Tracking alerts</h3>
            <ul className="space-y-1 text-sm">
              {alerts.data!.data.slice(0, 6).map((a) => (
                <li key={a.id} className="flex items-center gap-2"><AlertTriangle className="h-4 w-4 text-warning" /><span className="flex-1">{a.message}</span>{a.is_demo && <Badge tone="warning">Demo</Badge>}<span className="text-xs text-ink-faint">{timeAgo(a.occurred_at)}</span></li>
              ))}
            </ul>
          </div>
        )}

        {(trip.incidents?.length ?? 0) > 0 && (
          <div>
            <h3 className="mb-2 text-[13px] font-semibold">Incidents</h3>
            <ul className="space-y-1 text-sm">
              {trip.incidents!.map((i) => (
                <li key={i.id}><Link to={`/app/incidents/${i.id}`} className="flex items-center gap-2 hover:underline"><DomainStatus status={i.type} tones={{ BREAKDOWN: 'danger', ACCIDENT: 'danger' }} /><span className="flex-1 truncate">{i.description}</span><span className="text-xs text-ink-faint">{i.reference}</span></Link></li>
              ))}
            </ul>
          </div>
        )}
      </CardBody>

      <ConfirmDialog open={failing} onClose={() => setFailing(false)} tone="danger" title={`Abort ${trip.reference}?`}
        description="Undelivered orders are marked failed and can be rescheduled. The driver and vehicle are released (the vehicle stays out of service if it has unresolved defects)."
        confirmLabel="Abort trip" reason={{ label: 'Reason', minLength: 3 }} loading={fail.isPending} error={err}
        onConfirm={async (reason) => {
          try {
            await fail.mutateAsync({ action: 'fail', reason });
            toast.success('Trip aborted');
            setFailing(false);
          } catch (e) {
            setErr(isApiError(e) ? e.message : 'Failed');
          }
        }} />
    </Card>
  );
}
