import { useState } from 'react';
import { useParams } from 'react-router';
import { Check, Clock, MapPin, Navigation, PenLine, Truck, XCircle } from 'lucide-react';
import { useCancelPortalOrder, usePortalOrder } from '@/api/portal';
import { FleetMap, Marker, stopIcon, vehicleIcon } from '@/components/domain/FleetMap';
import { ProtectedImage } from '@/components/domain/Files';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DetailRow } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { cn, formatDate, formatDateTime, timeAgo } from '@/lib/utils';
import { PortalStatus, STEPS, stepIndex } from './shared';

function Progress({ status }: { status: Parameters<typeof stepIndex>[0] }) {
  const current = stepIndex(status);
  const stopped = status === 'FAILED' || status === 'RETURNED' || status === 'CANCELLED';
  return (
    <ol className="grid grid-cols-4 gap-2" aria-label="Order progress">
      {STEPS.map((s, i) => {
        const done = !stopped && i <= current;
        const active = !stopped && i === current;
        return (
          <li key={s.label} aria-current={active ? 'step' : undefined}>
            <span className={cn('block h-1.5 rounded-full', done ? 'bg-brand' : 'bg-line')} />
            <span className={cn('mt-2 flex items-center gap-1 text-xs font-medium sm:text-sm', active ? 'text-ink' : done ? 'text-ink-muted' : 'text-ink-faint')}>
              {done && !active && <Check className="h-3.5 w-3.5 text-brand" />}{s.label}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

export default function PortalOrderDetailPage() {
  const id = Number(useParams().id);
  const { data: o, error, isLoading, refetch } = usePortalOrder(id);
  const cancel = useCancelPortalOrder(id);
  const toast = useToast();
  const [cancelling, setCancelling] = useState(false);
  const [err, setErr] = useState<string>();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !o) return <Card><CardSkeleton lines={8} /></Card>;

  const pos = o.live?.position ?? null;
  const dest = o.live?.destination ?? null;
  const stopped = o.status === 'FAILED' || o.status === 'RETURNED' || o.status === 'CANCELLED';

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Orders', to: '/portal/orders' }, { label: o.reference }]}
        title={<span className="flex flex-wrap items-center gap-3">{o.reference} <PortalStatus status={o.status} label={o.status_label} /></span>}
        description={`Placed ${formatDateTime(o.created_at)}`}
        actions={o.can_cancel && <Button variant="danger-soft" icon={<XCircle className="h-4 w-4" />} onClick={() => setCancelling(true)}>Cancel order</Button>} />

      <Card className="mb-6">
        <CardBody className="space-y-4">
          {stopped ? (
            <div className={cn('flex items-start gap-3 rounded-lg px-4 py-3 text-sm', o.status === 'CANCELLED' ? 'bg-surface-sunken text-ink-muted' : 'bg-danger-soft text-danger')}>
              <XCircle className="mt-0.5 h-4 w-4 shrink-0" />
              <span><span className="font-medium">{o.status_label}.</span> {o.cancellation_reason ?? o.failure_reason ?? ''}</span>
            </div>
          ) : <Progress status={o.status} />}

          {o.delivery && !stopped && (
            <div className="grid gap-4 border-t border-line pt-4 text-sm sm:grid-cols-3">
              <div><div className="text-xs text-ink-muted">{o.delivery.is_running ? 'Estimated arrival' : 'Planned delivery'}</div><div className="mt-0.5 font-medium text-ink">{formatDateTime(o.delivery.estimated_arrival ?? o.delivery.scheduled_departure)}</div></div>
              {o.delivery.driver_first_name && <div><div className="text-xs text-ink-muted">Driver</div><div className="mt-0.5 font-medium text-ink">{o.delivery.driver_first_name}</div></div>}
              {o.delivery.vehicle && <div><div className="text-xs text-ink-muted">Vehicle</div><div className="mt-0.5 font-medium text-ink">{o.delivery.vehicle}</div></div>}
            </div>
          )}
        </CardBody>
      </Card>

      <div className="grid items-start gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          {o.live && (
            <Card>
              <CardHeader title={<span className="flex items-center gap-2"><Navigation className="h-4 w-4 text-brand" /> On the way</span>}
                description={o.live.stops_before !== null ? (o.live.stops_before === 0 ? 'You are the next stop.' : `${o.live.stops_before} stop${o.live.stops_before === 1 ? '' : 's'} before yours.`) : undefined} />
              {pos || dest ? (
                <>
                  {pos?.is_demo && <p className="border-b border-line bg-warning-soft px-5 py-2 text-xs text-warning">This position is simulated demonstration data, not a real vehicle location.</p>}
                  <FleetMap className="h-72 rounded-none border-0" fit={[...(pos ? [[pos.latitude, pos.longitude] as [number, number]] : []), ...(dest ? [[dest.latitude, dest.longitude] as [number, number]] : [])]}>
                    {pos && <Marker position={[pos.latitude, pos.longitude]} icon={vehicleIcon(o.delivery?.vehicle ?? 'Vehicle', { demo: pos.is_demo })} />}
                    {dest && <Marker position={[dest.latitude, dest.longitude]} icon={stopIcon('★')} />}
                  </FleetMap>
                  <p className="px-5 py-3 text-xs text-ink-faint">{pos?.recorded_at ? `Position updated ${timeAgo(pos.recorded_at)}. This page refreshes automatically.` : 'The vehicle has not shared a position yet.'}</p>
                </>
              ) : <p className="px-5 py-6 text-sm text-ink-muted">The vehicle has not shared a position yet.</p>}
            </Card>
          )}

          {o.proof.length > 0 && (
            <Card>
              <CardHeader title="Proof of delivery" />
              <div className="divide-y divide-line">
                {o.proof.map((p, i) => (
                  <div key={i} className="space-y-3 px-5 py-4">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                      {p.status === 'DELIVERED' ? <Check className="h-4 w-4 text-success" /> : <XCircle className="h-4 w-4 text-danger" />}
                      <span className="font-medium">{p.status === 'DELIVERED' ? `Received by ${p.recipient_name ?? '—'}` : `Not delivered: ${p.failure_reason ?? ''}`}</span>
                      <span className="text-ink-faint">· {formatDateTime(p.recorded_at)}</span>
                    </div>
                    {p.files.length > 0 && (
                      <div className="flex flex-wrap gap-3">
                        {p.files.filter((f) => f.is_image).map((f) => (
                          <figure key={f.id} className="space-y-1">
                            <ProtectedImage url={f.url} alt={f.kind === 'signature' ? 'Recipient signature' : 'Delivery photo'} className={cn('rounded-lg border border-line', f.kind === 'signature' ? 'h-24 w-48 bg-white object-contain' : 'h-32 w-44 object-cover')} />
                            <figcaption className="flex items-center gap-1 text-xs text-ink-faint">{f.kind === 'signature' ? <><PenLine className="h-3 w-3" /> Signature</> : 'Photo'}</figcaption>
                          </figure>
                        ))}
                      </div>
                    )}
                  </div>
                ))}
              </div>
            </Card>
          )}

          <Card>
            <CardHeader title="Shipment" />
            <CardBody className="py-1"><dl className="divide-y divide-line">
              <DetailRow label="Collect from"><span className="flex gap-1.5"><MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-ink-faint" />{o.pickup_address}</span></DetailRow>
              <DetailRow label="Deliver to"><span className="flex gap-1.5"><MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-brand" />{o.delivery_address}</span></DetailRow>
              <DetailRow label="Recipient">{[o.delivery_contact_name, o.delivery_contact_phone].filter(Boolean).join(' · ') || '—'}</DetailRow>
              <DetailRow label="Contents">{o.package_description ?? '—'}</DetailRow>
              <DetailRow label="Load">{o.cargo_weight_kg.toLocaleString()} kg · {o.quantity} package{o.quantity === 1 ? '' : 's'}</DetailRow>
              <DetailRow label="Requested date">{formatDate(o.requested_delivery_date)}</DetailRow>
              {o.special_instructions && <DetailRow label="Instructions"><span className="whitespace-pre-line">{o.special_instructions}</span></DetailRow>}
            </dl></CardBody>
            {o.items.length > 0 && (
              <div className="border-t border-line px-5 py-3">
                <div className="mb-2 text-xs font-medium text-ink-muted">Items</div>
                <ul className="space-y-1 text-sm">{o.items.map((it, i) => <li key={i} className="flex justify-between gap-3"><span>{it.description}{it.sku && <span className="text-ink-faint"> · {it.sku}</span>}</span><span className="tabular text-ink-muted">× {it.quantity}</span></li>)}</ul>
              </div>
            )}
          </Card>
        </div>

        <Card>
          <CardHeader title="History" />
          <ol className="space-y-4 px-5 py-4">
            {o.timeline.map((t, i) => (
              <li key={`${t.label}-${i}`} className="flex gap-3">
                <span className={cn('mt-1 flex h-5 w-5 shrink-0 items-center justify-center rounded-full', i === o.timeline.length - 1 ? 'bg-brand text-brand-ink' : 'bg-surface-sunken text-ink-muted')}>
                  {i === o.timeline.length - 1 ? <Truck className="h-3 w-3" /> : <Clock className="h-3 w-3" />}
                </span>
                <span><span className="block text-sm font-medium text-ink">{t.label}</span><span className="text-xs text-ink-faint">{formatDateTime(t.at)}</span></span>
              </li>
            ))}
          </ol>
        </Card>
      </div>

      <ConfirmDialog open={cancelling} onClose={() => { setCancelling(false); setErr(undefined); }} tone="danger" loading={cancel.isPending} error={err}
        title={`Cancel ${o.reference}?`} description="You can cancel until the order is scheduled for delivery." confirmLabel="Cancel order"
        reason={{ label: 'Reason', minLength: 3 }}
        onConfirm={async (reason) => {
          try {
            await cancel.mutateAsync(reason);
            toast.success('Order cancelled');
            setCancelling(false);
          } catch (e) {
            setErr(isApiError(e) ? e.message : 'Could not cancel the order');
          }
        }} />
    </>
  );
}
