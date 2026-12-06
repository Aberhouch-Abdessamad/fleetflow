import { useState } from 'react';
import { useOrders, useTripAction } from '@/api/operations';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { cn } from '@/lib/utils';
import type { Trip } from '@/types/models';

export function LinkOrdersModal({ trip, onClose }: { trip: Trip; onClose: () => void }) {
  const orders = useOrders({ plannable: 1, per_page: 100, sort: 'requested_delivery_date' });
  const link = useTripAction(trip.id);
  const toast = useToast();
  const [ids, setIds] = useState<number[]>([]);
  const available = (orders.data?.data ?? []).filter((o) => !trip.orders?.some((x) => x.id === o.id));
  const weight = available.filter((o) => ids.includes(o.id)).reduce((s, o) => s + o.cargo_weight_kg, 0);

  return (
    <Modal open onClose={onClose} locked={link.isPending} size="lg" title="Add orders to trip"
      description={trip.vehicle ? `Vehicle capacity ${trip.vehicle.capacity_kg.toLocaleString()} kg · current load ${trip.cargo_weight_kg.toLocaleString()} kg` : undefined}
      footer={<>
        <span className="mr-auto text-sm text-ink-muted">{ids.length} selected · +{weight.toLocaleString()} kg</span>
        <Button variant="secondary" onClick={onClose}>Cancel</Button>
        <Button disabled={!ids.length} loading={link.isPending} onClick={() => link.mutate({ action: 'link', order_ids: ids }, {
          onSuccess: () => { toast.success('Orders added'); onClose(); },
          onError: (e) => toast.apiError(e),
        })}>Add orders</Button>
      </>}>
      {available.length === 0 ? <EmptyState title="No confirmed orders waiting" /> : (
        <ul className="divide-y divide-line rounded-xl border border-line">
          {available.map((o) => {
            const on = ids.includes(o.id);
            return (
              <li key={o.id}>
                <label className={cn('flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm', on && 'bg-brand-soft/50')}>
                  <input type="checkbox" className="h-4 w-4 accent-[var(--brand)]" checked={on} onChange={() => setIds((x) => (on ? x.filter((i) => i !== o.id) : [...x, o.id]))} />
                  <span className="font-semibold">{o.reference}</span>
                  <span className="min-w-0 flex-1 truncate text-ink-muted">{o.customer?.name} · {o.delivery_address}</span>
                  <span className="tabular text-xs">{o.cargo_weight_kg.toLocaleString()} kg</span>
                </label>
              </li>
            );
          })}
        </ul>
      )}
    </Modal>
  );
}
