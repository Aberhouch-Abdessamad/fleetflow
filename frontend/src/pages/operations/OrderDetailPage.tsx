import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router';
import { CheckCircle2, Copy, Pencil, RotateCcw, Undo2, XCircle } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useOrder, useOrderAction } from '@/api/operations';
import { FileLink, ProtectedImage } from '@/components/domain/Files';
import { HistoryTimeline } from '@/components/domain/HistoryTimeline';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DetailRow } from '@/components/ui/Misc';
import { KeyFacts, PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDate, formatDateTime } from '@/lib/utils';
import { OrderForm } from './OrderForm';

type Confirm = 'confirm' | 'cancel' | 'reschedule' | 'return';

export default function OrderDetailPage() {
  const id = Number(useParams().id);
  const { data: order, error, isLoading, refetch } = useOrder(id);
  const canManage = usePermission('orders.manage');
  const action = useOrderAction(id);
  const toast = useToast();
  const [editing, setEditing] = useState(false);
  const [confirm, setConfirm] = useState<Confirm | null>(null);
  const [err, setErr] = useState<string>();
  useEffect(() => setErr(undefined), [confirm]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !order) return <Card><CardSkeleton lines={8} /></Card>;

  const trackingUrl = order.tracking_token ? `${window.location.origin}/track/${order.tracking_token}` : null;
  const editable = order.status === 'PENDING' || order.status === 'CONFIRMED';

  const run = async (reason: string) => {
    try {
      if (confirm === 'confirm') await action.mutateAsync({ action: 'confirm' });
      if (confirm === 'cancel') await action.mutateAsync({ action: 'cancel', reason });
      if (confirm === 'reschedule' || confirm === 'return') await action.mutateAsync({ action: 'resolve-failure', resolution: confirm, ...(reason ? { note: reason } : {}) });
      toast.success('Order updated');
      setConfirm(null);
    } catch (e) {
      setErr(isApiError(e) ? e.message : 'Failed');
    }
  };

  return (
    <>
      <PageHeader
        breadcrumbs={[{ label: 'Orders', to: '/app/orders' }, { label: order.reference }]}
        title={<span className="flex items-center gap-3">{order.reference} <DomainStatus status={order.status} />{order.source === 'PORTAL' && <Badge tone="brand">Customer portal</Badge>}</span>}
        description={order.customer ? `${order.customer.name}${order.customer.company_name ? ` · ${order.customer.company_name}` : ''}` : undefined}
        actions={canManage && (
          <>
            {order.status === 'PENDING' && <Button icon={<CheckCircle2 className="h-4 w-4" />} onClick={() => setConfirm('confirm')}>Confirm order</Button>}
            {order.status === 'FAILED' && <>
              <Button icon={<RotateCcw className="h-4 w-4" />} onClick={() => setConfirm('reschedule')}>Reschedule</Button>
              <Button variant="secondary" icon={<Undo2 className="h-4 w-4" />} onClick={() => setConfirm('return')}>Mark returned</Button>
            </>}
            {editable && <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setEditing(true)}>Edit</Button>}
            {['PENDING', 'CONFIRMED', 'ASSIGNED'].includes(order.status) && <Button variant="danger-soft" icon={<XCircle className="h-4 w-4" />} onClick={() => setConfirm('cancel')}>Cancel</Button>}
          </>
        )}
      />

      <KeyFacts items={[
        { label: 'Customer', value: order.customer?.name ?? '—', hint: order.customer?.company_name ?? undefined },
        { label: 'Requested delivery', value: formatDate(order.requested_delivery_date) },
        { label: 'Load', value: `${order.cargo_weight_kg.toLocaleString()} kg`, hint: `${order.quantity} package${order.quantity === 1 ? '' : 's'}` },
        { label: 'Priority', value: order.priority.charAt(0) + order.priority.slice(1).toLowerCase() },
        { label: order.delivered_at ? 'Delivered' : 'Created', value: formatDateTime(order.delivered_at ?? order.created_at) },
      ]} />

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <Card>
            <CardHeader title="Delivery" />
            <CardBody className="py-1"><dl className="divide-y divide-line">
              <DetailRow label="Pickup">{order.pickup_address}</DetailRow>
              <DetailRow label="Deliver to">{order.delivery_address}</DetailRow>
              <DetailRow label="Recipient">{[order.delivery_contact_name, order.delivery_contact_phone].filter(Boolean).join(' · ') || '—'}</DetailRow>
              <DetailRow label="Requested">{formatDate(order.requested_delivery_date)}</DetailRow>
              <DetailRow label="Priority"><DomainStatus status={order.priority} /></DetailRow>
              <DetailRow label="Cargo">{order.cargo_weight_kg.toLocaleString()} kg · {order.quantity} pcs{order.package_description && ` · ${order.package_description}`}</DetailRow>
              {order.special_instructions && <DetailRow label="Instructions">{order.special_instructions}</DetailRow>}
              {order.failure_reason && <DetailRow label="Failure"><span className="text-danger">{order.failure_reason}</span></DetailRow>}
              {order.cancellation_reason && <DetailRow label="Cancelled">{order.cancellation_reason}</DetailRow>}
              {order.delivered_at && <DetailRow label="Delivered">{formatDateTime(order.delivered_at)}</DetailRow>}
            </dl></CardBody>
          </Card>

          {order.items && order.items.length > 0 && (
            <Card>
              <CardHeader title="Items" />
              <table className="w-full text-sm">
                <thead><tr className="border-b border-line bg-surface-muted text-left text-xs font-medium text-ink-muted">
                  <th className="px-5 py-2.5">Description</th><th className="px-5 py-2.5">SKU</th><th className="px-5 py-2.5 text-right">Qty</th><th className="px-5 py-2.5 text-right">Weight</th>
                </tr></thead>
                <tbody className="divide-y divide-line">
                  {order.items.map((i) => (
                    <tr key={i.id}><td className="px-5 py-2.5">{i.description}</td><td className="px-5 py-2.5 text-ink-muted">{i.sku ?? '—'}</td>
                      <td className="px-5 py-2.5 text-right tabular">{i.quantity}</td><td className="px-5 py-2.5 text-right tabular">{(i.quantity * i.unit_weight_kg).toLocaleString()} kg</td></tr>
                  ))}
                </tbody>
              </table>
            </Card>
          )}

          {order.deliveries && order.deliveries.some((d) => d.status !== 'PENDING') && (
            <Card>
              <CardHeader title="Proof of delivery" />
              <CardBody className="space-y-4">
                {order.deliveries.filter((d) => d.status !== 'PENDING').map((d) => (
                  <div key={d.id} className="rounded-xl border border-line p-4">
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                      <DomainStatus status={d.status} />
                      <span className="text-ink-muted">{formatDateTime(d.recorded_at)} · {d.recorded_by?.name}</span>
                      {d.recipient_name && <span>Received by <strong>{d.recipient_name}</strong></span>}
                    </div>
                    {d.failure_reason && <p className="mt-2 text-sm text-danger">{d.failure_reason}</p>}
                    {d.notes && <p className="mt-2 text-sm text-ink-muted">{d.notes}</p>}
                    {d.evidence && d.evidence.length > 0 && (
                      <div className="mt-3 flex flex-wrap gap-3">
                        {d.evidence.map((a) => a.is_image ? (
                          <figure key={a.id} className="w-32">
                            <ProtectedImage url={a.url} alt={a.collection} className={`h-24 w-32 rounded-lg border border-line ${a.collection === 'signature' ? 'bg-white object-contain' : ''}`} />
                            <figcaption className="mt-1 text-[11px] text-ink-faint">{a.collection === 'signature' ? 'Signature' : 'Photo'}</figcaption>
                          </figure>
                        ) : <FileLink key={a.id} url={a.url}>{a.name}</FileLink>)}
                      </div>
                    )}
                  </div>
                ))}
              </CardBody>
            </Card>
          )}
        </div>

        <div className="space-y-6">
          {trackingUrl && (
            <Card>
              <CardHeader title="Customer tracking link" description="Limited view: status and timeline only." />
              <CardBody className="flex items-center gap-2">
                <input readOnly value={trackingUrl} aria-label="Tracking link" className="h-9 min-w-0 flex-1 rounded-lg border border-line bg-surface-muted px-3 text-xs" />
                <Button size="sm" variant="secondary" icon={<Copy className="h-3.5 w-3.5" />} onClick={() => void navigator.clipboard.writeText(trackingUrl).then(() => toast.success('Link copied'))}>Copy</Button>
              </CardBody>
            </Card>
          )}
          {order.trips && order.trips.length > 0 && (
            <Card>
              <CardHeader title="Trips" />
              <ul className="divide-y divide-line">
                {order.trips.map((t) => (
                  <li key={t.id}><Link to={`/app/trips/${t.id}`} className="flex items-center justify-between px-5 py-3 hover:bg-surface-muted">
                    <span><span className="font-semibold">{t.reference}</span><span className="block text-xs text-ink-faint">{formatDateTime(t.planned_departure_at)}</span></span>
                    <DomainStatus status={t.status} />
                  </Link></li>
                ))}
              </ul>
            </Card>
          )}
          <Card>
            <CardHeader title="Status history" />
            <CardBody><HistoryTimeline entries={order.history ?? []} /></CardBody>
          </Card>
        </div>
      </div>

      {editing && <OrderForm order={order} onClose={() => setEditing(false)} />}
      {confirm && (
        <ConfirmDialog
          open
          onClose={() => setConfirm(null)}
          onConfirm={run}
          loading={action.isPending}
          error={err}
          tone={confirm === 'cancel' ? 'danger' : 'primary'}
          title={{ confirm: 'Confirm this order?', cancel: 'Cancel this order?', reschedule: 'Reschedule delivery?', return: 'Mark as returned?' }[confirm]}
          description={{
            confirm: 'Confirmed orders can be planned onto trips. The customer is notified by email.',
            cancel: 'Cancelled orders cannot be reopened. Orders already on a trip must be removed from it first.',
            reschedule: 'The order goes back to the planning queue for a new delivery attempt.',
            return: 'The goods were returned to the sender. This closes the order.',
          }[confirm]}
          confirmLabel={{ confirm: 'Confirm order', cancel: 'Cancel order', reschedule: 'Reschedule', return: 'Mark returned' }[confirm]}
          {...(confirm === 'cancel' ? { reason: { label: 'Reason', minLength: 3 } } : {})}
        />
      )}
    </>
  );
}
