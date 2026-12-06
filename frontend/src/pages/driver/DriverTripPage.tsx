import { useState } from 'react';
import { useParams } from 'react-router';
import { Check, MapPin, Phone, Truck, X } from 'lucide-react';
import { useRespondToTrip, useTrip } from '@/api/operations';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDateTime } from '@/lib/utils';
import { DriverTripExecution } from './DriverTripExecution';

export default function DriverTripPage() {
  const id = Number(useParams().id);
  const { data: trip, error, isLoading, refetch } = useTrip(id, { driver: true });
  const respond = useRespondToTrip(id);
  const toast = useToast();
  const [rejecting, setRejecting] = useState(false);
  const [err, setErr] = useState<string>();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !trip) return <Card><CardSkeleton /></Card>;

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between gap-2">
        <h1 className="text-xl font-semibold">{trip.reference}</h1>
        <DomainStatus status={trip.status} />
      </div>

      <Card>
        <CardBody className="space-y-3 text-sm">
          <div className="flex gap-3"><MapPin className="mt-0.5 h-4 w-4 shrink-0 text-ink-faint" /><div><div className="text-xs text-ink-faint">From</div>{trip.origin_address}</div></div>
          <div className="flex gap-3"><MapPin className="mt-0.5 h-4 w-4 shrink-0 text-accent" /><div><div className="text-xs text-ink-faint">To</div>{trip.destination_address}</div></div>
          <div className="flex gap-3"><Truck className="mt-0.5 h-4 w-4 shrink-0 text-ink-faint" /><div>{trip.vehicle ? `${trip.vehicle.registration_number} · ${trip.vehicle.name}` : '—'} · {trip.cargo_weight_kg.toLocaleString()} kg</div></div>
          <div className="grid grid-cols-2 gap-3 border-t border-line pt-3">
            <div><div className="text-xs text-ink-faint">Departure</div><div className="font-semibold">{formatDateTime(trip.planned_departure_at)}</div></div>
            <div><div className="text-xs text-ink-faint">Arrival</div><div className="font-semibold">{formatDateTime(trip.expected_arrival_at)}</div></div>
          </div>
          {trip.notes && <p className="rounded-xl bg-surface-sunken p-3 text-ink-muted">{trip.notes}</p>}
        </CardBody>
      </Card>

      {trip.status === 'ASSIGNED' && (
        <div className="grid grid-cols-2 gap-3">
          <Button size="lg" variant="danger-soft" icon={<X className="h-5 w-5" />} onClick={() => setRejecting(true)}>Reject</Button>
          <Button size="lg" icon={<Check className="h-5 w-5" />} loading={respond.isPending}
            onClick={() => respond.mutate({ accept: true }, { onSuccess: () => toast.success('Trip accepted'), onError: (e) => toast.apiError(e) })}>Accept</Button>
        </div>
      )}

      <DriverTripExecution trip={trip} />

      <section>
        <h2 className="mb-2 text-sm font-semibold">Stops</h2>
        <ol className="space-y-2">
          {(trip.stops ?? []).map((s, i) => {
            const order = trip.orders?.find((o) => o.id === s.order_id);
            return (
              <li key={s.id} className="rounded-xl border border-line bg-surface p-4">
                <div className="flex items-center gap-2">
                  <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand text-xs font-semibold text-brand-ink">{i + 1}</span>
                  <span className="font-semibold">{order?.reference ?? s.type}</span>
                  <span className="ml-auto"><DomainStatus status={s.status} /></span>
                </div>
                <p className="mt-2 text-sm">{s.address}</p>
                {order?.special_instructions && <p className="mt-1 text-xs text-warning">{order.special_instructions}</p>}
                {s.contact_phone && <a href={`tel:${s.contact_phone}`} className="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-accent"><Phone className="h-4 w-4" /> {s.contact_name ?? s.contact_phone}</a>}
              </li>
            );
          })}
        </ol>
      </section>

      <ConfirmDialog open={rejecting} onClose={() => setRejecting(false)} tone="danger" title="Reject this trip?" description="Your dispatcher will be notified and will reassign the trip."
        confirmLabel="Reject trip" reason={{ label: 'Reason', minLength: 3, placeholder: 'e.g. Not available at that time' }} loading={respond.isPending} error={err}
        onConfirm={async (reason) => {
          try {
            await respond.mutateAsync({ accept: false, reason });
            toast.success('Trip rejected');
            setRejecting(false);
          } catch (e) {
            setErr(isApiError(e) ? e.message : 'Failed');
          }
        }} />
    </div>
  );
}
