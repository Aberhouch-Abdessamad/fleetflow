import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router';
import { AlertTriangle, ArrowDown, ArrowUp, CalendarCheck, Pencil, Plus, UserMinus, UserPlus, X, XCircle } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useTrip, useTripAction } from '@/api/operations';
import { HistoryTimeline } from '@/components/domain/HistoryTimeline';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DetailRow } from '@/components/ui/Misc';
import { KeyFacts, PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDateTime, humanize } from '@/lib/utils';
import type { Trip } from '@/types/models';
import { AssignModal } from './AssignModal';
import { LinkOrdersModal } from './LinkOrdersModal';
import { TripForm } from './TripForm';
import { TripExecutionPanel } from './TripExecutionPanel';

const EDITABLE = ['DRAFT', 'SCHEDULED', 'ASSIGNED', 'ACCEPTED', 'REJECTED'];
const ASSIGNABLE = ['SCHEDULED', 'ASSIGNED', 'ACCEPTED', 'REJECTED'];

function Stops({ trip, editable }: { trip: Trip; editable: boolean }) {
  const action = useTripAction(trip.id);
  const toast = useToast();
  const stops = trip.stops ?? [];
  const deliveries = new Map((trip.deliveries ?? []).map((d) => [d.order_id, d]));
  const orders = new Map((trip.orders ?? []).map((o) => [o.id, o]));

  const move = (index: number, dir: -1 | 1) => {
    const ids = stops.map((s) => s.id);
    const target = index + dir;
    if (target < 0 || target >= ids.length) return;
    [ids[index], ids[target]] = [ids[target] as number, ids[index] as number];
    action.mutate({ action: 'reorder', stop_ids: ids }, { onError: (e) => toast.apiError(e) });
  };

  if (stops.length === 0) return <EmptyState title="No stops yet" description="Add confirmed orders to create delivery stops." />;

  return (
    <ol className="divide-y divide-line">
      {stops.map((s, i) => {
        const order = s.order_id ? orders.get(s.order_id) : undefined;
        const delivery = s.order_id ? deliveries.get(s.order_id) : undefined;
        return (
          <li key={s.id} className="flex items-start gap-3 px-5 py-3.5">
            <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-semibold text-brand-ink">{i + 1}</span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center gap-2 text-sm">
                {order ? <Link to={`/app/orders/${order.id}`} className="font-semibold hover:underline">{order.reference}</Link> : <span className="font-semibold">{humanize(s.type.toLowerCase())}</span>}
                <DomainStatus status={s.status} />
                {delivery && delivery.status !== 'PENDING' && <DomainStatus status={delivery.status} />}
              </div>
              <div className="text-sm text-ink-muted">{s.address}</div>
              <div className="text-xs text-ink-faint">
                {[order?.customer?.name, s.contact_name, s.contact_phone, order ? `${order.cargo_weight_kg.toLocaleString()} kg` : null].filter(Boolean).join(' · ')}
              </div>
            </div>
            {editable && (
              <div className="flex shrink-0 items-center">
                <Button variant="ghost" size="icon" aria-label="Move up" disabled={i === 0 || action.isPending} onClick={() => move(i, -1)}><ArrowUp className="h-4 w-4" /></Button>
                <Button variant="ghost" size="icon" aria-label="Move down" disabled={i === stops.length - 1 || action.isPending} onClick={() => move(i, 1)}><ArrowDown className="h-4 w-4" /></Button>
                {s.order_id && <Button variant="ghost" size="icon" aria-label="Remove order from trip" onClick={() => action.mutate({ action: 'unlink', order_id: s.order_id as number }, { onSuccess: () => toast.success('Order removed'), onError: (e) => toast.apiError(e) })}><X className="h-4 w-4" /></Button>}
              </div>
            )}
          </li>
        );
      })}
    </ol>
  );
}

export default function TripDetailPage() {
  const id = Number(useParams().id);
  const { data: trip, error, isLoading, refetch } = useTrip(id);
  const canManage = usePermission('trips.manage');
  const canAssign = usePermission('trips.assign');
  const canCancel = usePermission('trips.cancel');
  const action = useTripAction(id);
  const toast = useToast();
  const [modal, setModal] = useState<'edit' | 'assign' | 'orders' | 'cancel' | 'unassign' | null>(null);
  const [err, setErr] = useState<string>();
  useEffect(() => setErr(undefined), [modal]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !trip) return <Card><CardSkeleton lines={10} /></Card>;

  const editable = EDITABLE.includes(trip.status) && canManage;
  const currentAssignment = trip.assignments?.find((a) => a.status === 'PENDING' || a.status === 'ACCEPTED');

  return (
    <>
      <PageHeader
        breadcrumbs={[{ label: 'Trips', to: '/app/trips' }, { label: trip.reference }]}
        title={<span className="flex flex-wrap items-center gap-3">{trip.reference} <DomainStatus status={trip.status} /> <DomainStatus status={trip.priority} /></span>}
        description={`${humanize(trip.trip_type.toLowerCase())} · ${trip.origin_address} → ${trip.destination_address}`}
        actions={<>
          {trip.status === 'DRAFT' && canManage && <Button icon={<CalendarCheck className="h-4 w-4" />} loading={action.isPending} onClick={() => action.mutate({ action: 'schedule' }, { onSuccess: () => toast.success('Trip scheduled'), onError: (e) => toast.apiError(e) })}>Schedule</Button>}
          {ASSIGNABLE.includes(trip.status) && canAssign && <Button icon={<UserPlus className="h-4 w-4" />} onClick={() => setModal('assign')}>{trip.driver ? 'Reassign' : 'Assign'}</Button>}
          {['ASSIGNED', 'ACCEPTED'].includes(trip.status) && canAssign && <Button variant="secondary" icon={<UserMinus className="h-4 w-4" />} onClick={() => setModal('unassign')}>Unassign</Button>}
          {editable && <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setModal('edit')}>Edit</Button>}
          {EDITABLE.includes(trip.status) && canCancel && <Button variant="danger-soft" icon={<XCircle className="h-4 w-4" />} onClick={() => setModal('cancel')}>Cancel trip</Button>}
        </>}
      />

      <KeyFacts items={[
        { label: trip.actual_departure_at ? 'Departed' : 'Planned departure', value: formatDateTime(trip.actual_departure_at ?? trip.planned_departure_at) },
        { label: trip.actual_arrival_at ? 'Arrived' : 'Expected arrival', value: formatDateTime(trip.actual_arrival_at ?? trip.expected_arrival_at) },
        { label: 'Driver', value: trip.driver?.full_name ?? <span className="font-normal text-ink-faint">Unassigned</span>, hint: trip.driver?.phone },
        { label: 'Vehicle', value: trip.vehicle?.registration_number ?? <span className="font-normal text-ink-faint">Unassigned</span>, hint: trip.vehicle?.name },
        { label: 'Cargo', value: `${trip.cargo_weight_kg.toLocaleString()} kg`, hint: `${trip.orders_count ?? trip.orders?.length ?? 0} orders` },
        { label: 'Distance', value: trip.distance_driven_km !== null ? `${trip.distance_driven_km.toLocaleString()} km` : trip.planned_distance_km !== null ? `${trip.planned_distance_km.toLocaleString()} km` : '—', hint: trip.distance_driven_km !== null ? 'Driven' : 'Planned' },
      ]} />

      {(trip.status === 'REJECTED' || trip.status === 'DELAYED' || trip.status === 'FAILED' || trip.status === 'CANCELLED' || trip.is_late_start) && (
        <div className="mb-6 flex items-start gap-3 rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 text-sm text-warning">
          <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
          <span>
            {trip.status === 'REJECTED' && <>The driver rejected this trip{trip.status_reason ? `: “${trip.status_reason}”` : ''}. Assign another driver.</>}
            {trip.status === 'DELAYED' && <>Trip delayed{trip.status_reason ? `: ${trip.status_reason}` : ''}.</>}
            {trip.status === 'FAILED' && <>Trip failed{trip.status_reason ? `: ${trip.status_reason}` : ''}.</>}
            {trip.status === 'CANCELLED' && <>Trip cancelled{trip.status_reason ? `: ${trip.status_reason}` : ''}.</>}
            {trip.is_late_start && <>Planned departure was {formatDateTime(trip.planned_departure_at)} and the trip has not started.</>}
          </span>
        </div>
      )}

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <TripExecutionPanel trip={trip} />
          <Card>
            <CardHeader title="Route & schedule" />
            <CardBody className="py-1">
              <dl className="grid divide-y divide-line md:grid-cols-2 md:divide-y-0">
                <div className="divide-y divide-line md:pr-6">
                  <DetailRow label="Planned departure">{formatDateTime(trip.planned_departure_at)}</DetailRow>
                  <DetailRow label="Expected arrival">{formatDateTime(trip.expected_arrival_at)}</DetailRow>
                  <DetailRow label="Actual departure">{formatDateTime(trip.actual_departure_at)}</DetailRow>
                  <DetailRow label="Actual arrival">{formatDateTime(trip.actual_arrival_at)}</DetailRow>
                </div>
                <div className="divide-y divide-line md:pl-6">
                  <DetailRow label="Cargo">{trip.cargo_weight_kg.toLocaleString()} kg</DetailRow>
                  <DetailRow label="Planned distance">{trip.planned_distance_km !== null ? `${trip.planned_distance_km} km` : '—'}</DetailRow>
                  <DetailRow label="Driven">{trip.distance_driven_km !== null ? `${trip.distance_driven_km} km (${trip.departure_mileage?.toLocaleString()} → ${trip.arrival_mileage?.toLocaleString()})` : '—'}</DetailRow>
                  <DetailRow label="Branch">{trip.branch?.name ?? '—'}</DetailRow>
                </div>
              </dl>
              {trip.notes && <p className="border-t border-line py-3 text-sm text-ink-muted">{trip.notes}</p>}
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Stops & orders" description={`${trip.stops?.length ?? 0} stops in delivery order`}
              actions={editable && <Button size="sm" icon={<Plus className="h-4 w-4" />} onClick={() => setModal('orders')}>Add orders</Button>} />
            <Stops trip={trip} editable={editable} />
          </Card>
        </div>

        <div className="space-y-6">
          <Card>
            <CardHeader title="Assignment" />
            <CardBody className="py-1">
              <dl className="divide-y divide-line">
                <DetailRow label="Driver">{trip.driver ? <Link className="font-semibold hover:underline" to={`/app/drivers/${trip.driver.id}`}>{trip.driver.full_name}</Link> : <span className="text-ink-faint">Unassigned</span>}{trip.driver && <span className="block text-xs text-ink-faint">{trip.driver.phone}</span>}</DetailRow>
                <DetailRow label="Vehicle">{trip.vehicle ? <Link className="font-semibold hover:underline" to={`/app/vehicles/${trip.vehicle.id}`}>{trip.vehicle.registration_number}</Link> : <span className="text-ink-faint">Unassigned</span>}{trip.vehicle && <span className="block text-xs text-ink-faint">{trip.vehicle.name} · {trip.vehicle.capacity_kg.toLocaleString()} kg</span>}</DetailRow>
                <DetailRow label="Driver response">{currentAssignment ? <DomainStatus status={currentAssignment.status} /> : '—'}</DetailRow>
              </dl>
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Status history" />
            <CardBody><HistoryTimeline entries={trip.history ?? []} /></CardBody>
          </Card>
          {trip.assignments && trip.assignments.length > 0 && (
            <Card>
              <CardHeader title="Assignment history" />
              <ul className="divide-y divide-line text-sm">
                {trip.assignments.map((a) => (
                  <li key={a.id} className="px-5 py-3">
                    <div className="flex items-center justify-between gap-2"><span className="font-medium">{a.driver?.full_name} · {a.vehicle?.registration_number}</span><DomainStatus status={a.status} /></div>
                    <div className="text-xs text-ink-faint">{formatDateTime(a.created_at)} by {a.assigned_by?.name ?? '—'}{a.response_note && ` · “${a.response_note}”`}</div>
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </div>
      </div>

      {modal === 'edit' && <TripForm trip={trip} onClose={() => setModal(null)} />}
      {modal === 'assign' && <AssignModal trip={trip} onClose={() => setModal(null)} />}
      {modal === 'orders' && <LinkOrdersModal trip={trip} onClose={() => setModal(null)} />}
      {(modal === 'cancel' || modal === 'unassign') && (
        <ConfirmDialog open onClose={() => setModal(null)} loading={action.isPending} error={err} tone={modal === 'cancel' ? 'danger' : 'primary'}
          title={modal === 'cancel' ? `Cancel ${trip.reference}?` : 'Remove driver and vehicle?'}
          description={modal === 'cancel' ? 'The driver and vehicle are released and the orders return to the planning queue.' : 'The trip returns to the assignment queue. The driver is released.'}
          confirmLabel={modal === 'cancel' ? 'Cancel trip' : 'Unassign'}
          {...(modal === 'cancel' ? { reason: { label: 'Reason', minLength: 3 } } : {})}
          onConfirm={async (reason) => {
            try {
              await action.mutateAsync(modal === 'cancel' ? { action: 'cancel', reason } : { action: 'unassign' });
              toast.success(modal === 'cancel' ? 'Trip cancelled' : 'Trip unassigned');
              setModal(null);
            } catch (e) {
              setErr(isApiError(e) ? e.message : 'Failed');
            }
          }}
        />
      )}
    </>
  );
}
