import { Link } from 'react-router';
import { ChevronRight, MapPin, Package } from 'lucide-react';
import { Badge, type Tone } from '@/components/ui/Badge';
import { formatDate } from '@/lib/utils';
import type { OrderStatus, PortalOrderSummary } from '@/types/models';

export const PORTAL_TONES: Record<OrderStatus, Tone> = {
  PENDING: 'neutral', CONFIRMED: 'neutral', ASSIGNED: 'info', PICKED_UP: 'info', IN_TRANSIT: 'info', OUT_FOR_DELIVERY: 'info',
  DELIVERED: 'success', FAILED: 'danger', RETURNED: 'warning', CANCELLED: 'neutral',
};

export function PortalStatus({ status, label }: { status: OrderStatus; label: string }) {
  return <Badge tone={PORTAL_TONES[status]} dot>{label}</Badge>;
}

/** The customer-facing steps of an order. */
export const STEPS: { label: string; statuses: OrderStatus[] }[] = [
  { label: 'Received', statuses: ['PENDING', 'CONFIRMED'] },
  { label: 'Scheduled', statuses: ['ASSIGNED'] },
  { label: 'On the way', statuses: ['PICKED_UP', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'] },
  { label: 'Delivered', statuses: ['DELIVERED'] },
];

export function stepIndex(status: OrderStatus): number {
  return STEPS.findIndex((s) => s.statuses.includes(status));
}

export function OrderRow({ order }: { order: PortalOrderSummary }) {
  return (
    <Link to={`/portal/orders/${order.id}`} className="flex items-center gap-4 px-5 py-4 transition-colors hover:bg-surface-muted">
      <span className="hidden h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted sm:flex"><Package className="h-5 w-5" /></span>
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <span className="font-medium text-ink">{order.reference}</span>
          <PortalStatus status={order.status} label={order.status_label} />
        </div>
        <div className="mt-0.5 flex items-center gap-1 truncate text-sm text-ink-muted"><MapPin className="h-3.5 w-3.5 shrink-0" /><span className="truncate">{order.delivery_address}</span></div>
        <div className="text-xs text-ink-faint">
          {order.package_description ? `${order.package_description} · ` : ''}{order.cargo_weight_kg.toLocaleString()} kg
          {order.delivered_at ? ` · delivered ${formatDate(order.delivered_at)}` : order.requested_delivery_date ? ` · requested for ${formatDate(order.requested_delivery_date)}` : ` · placed ${formatDate(order.created_at)}`}
        </div>
      </div>
      <ChevronRight className="h-4 w-4 shrink-0 text-ink-faint" />
    </Link>
  );
}
