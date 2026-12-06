import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useOrders, useSaveTrip } from '@/api/operations';
import { branches } from '@/api/resources';
import { Button } from '@/components/ui/Button';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import { cn } from '@/lib/utils';
import type { Trip } from '@/types/models';

const optNum = z.union([z.literal(''), z.coerce.number()]).transform((v) => (v === '' ? null : v));
const schema = z.object({
  trip_type: z.enum(['DELIVERY', 'PICKUP', 'TRANSFER', 'SERVICE']),
  priority: z.enum(['LOW', 'NORMAL', 'HIGH', 'URGENT']),
  branch_id: z.string(),
  origin_address: z.string().trim().min(1, 'Required').max(255),
  origin_latitude: optNum,
  origin_longitude: optNum,
  destination_address: z.string().trim().min(1, 'Required').max(255),
  destination_latitude: optNum,
  destination_longitude: optNum,
  planned_departure_at: z.string(),
  expected_arrival_at: z.string(),
  cargo_weight_kg: z.coerce.number().min(0),
  planned_distance_km: optNum,
  notes: z.string().max(2000),
  schedule: z.boolean(),
}).refine((v) => !v.planned_departure_at || !v.expected_arrival_at || v.expected_arrival_at > v.planned_departure_at, { path: ['expected_arrival_at'], message: 'Must be after departure' })
  .refine((v) => !v.schedule || (v.planned_departure_at && v.expected_arrival_at), { path: ['planned_departure_at'], message: 'Times are required to schedule' });
type In = z.input<typeof schema>;
type Out = z.output<typeof schema>;

/** datetime-local value ↔ ISO */
const toLocal = (iso: string | null | undefined) => (iso ? new Date(new Date(iso).getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '');
const toIso = (local: string) => (local ? new Date(local).toISOString() : null);

export function TripForm({ trip, onClose, onSaved, initialOrderIds = [] }: { trip: Trip | null; onClose: () => void; onSaved?: (t: Trip) => void; initialOrderIds?: number[] }) {
  const save = useSaveTrip();
  const toast = useToast();
  const branchList = branches.useList({ per_page: 100, sort: 'name' });
  const plannable = useOrders({ plannable: 1, per_page: 100, sort: 'requested_delivery_date' }, !trip);
  const [orderIds, setOrderIds] = useState<number[]>(initialOrderIds);

  const { register, handleSubmit, setError, formState: { errors } } = useForm<In, unknown, Out>({
    resolver: zodResolver(schema),
    defaultValues: {
      trip_type: trip?.trip_type ?? 'DELIVERY', priority: trip?.priority ?? 'NORMAL', branch_id: trip?.branch?.id.toString() ?? '',
      origin_address: trip?.origin_address ?? '', origin_latitude: trip?.origin_latitude?.toString() ?? '', origin_longitude: trip?.origin_longitude?.toString() ?? '',
      destination_address: trip?.destination_address ?? '', destination_latitude: trip?.destination_latitude?.toString() ?? '', destination_longitude: trip?.destination_longitude?.toString() ?? '',
      planned_departure_at: toLocal(trip?.planned_departure_at), expected_arrival_at: toLocal(trip?.expected_arrival_at),
      cargo_weight_kg: trip?.cargo_weight_kg ?? 0, planned_distance_km: trip?.planned_distance_km?.toString() ?? '', notes: trip?.notes ?? '', schedule: !trip,
    },
  });

  const selectedWeight = (plannable.data?.data ?? []).filter((o) => orderIds.includes(o.id)).reduce((s, o) => s + o.cargo_weight_kg, 0);

  const onSubmit = handleSubmit(async (v) => {
    const { schedule, branch_id, planned_departure_at, expected_arrival_at, notes, ...rest } = v;
    try {
      const saved = await save.mutateAsync({
        ...(trip ? { id: trip.id } : {}),
        input: {
          ...rest,
          branch_id: branch_id ? Number(branch_id) : null,
          planned_departure_at: toIso(planned_departure_at),
          expected_arrival_at: toIso(expected_arrival_at),
          notes: notes || null,
          ...(trip ? {} : { schedule, order_ids: orderIds }),
        },
      });
      toast.success(trip ? 'Trip updated' : `Trip ${saved.reference} created`);
      onSaved?.(saved);
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  return (
    <Modal open onClose={onClose} locked={save.isPending} size="lg" title={trip ? `Edit ${trip.reference}` : 'Plan a trip'}
      description={trip ? 'Schedule and cargo changes are re-checked against the current assignment.' : 'Define the route and schedule, then link confirmed orders. Assign a driver and vehicle next.'}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="trip-form" loading={save.isPending}>{trip ? 'Save changes' : 'Create trip'}</Button></>}>
      <form id="trip-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-6" noValidate>
        <Select containerClassName="sm:col-span-2" label="Type" options={['DELIVERY', 'PICKUP', 'TRANSFER', 'SERVICE'].map((t) => ({ value: t, label: t.charAt(0) + t.slice(1).toLowerCase() }))} {...register('trip_type')} />
        <Select containerClassName="sm:col-span-2" label="Priority" options={['LOW', 'NORMAL', 'HIGH', 'URGENT'].map((t) => ({ value: t, label: t.charAt(0) + t.slice(1).toLowerCase() }))} {...register('priority')} />
        <Select containerClassName="sm:col-span-2" label="Branch" placeholder="None" options={(branchList.data?.data ?? []).map((b) => ({ value: b.id, label: b.name }))} {...register('branch_id')} />
        <Input containerClassName="sm:col-span-6" label="Origin" required placeholder="Depot or pickup address" error={errors.origin_address?.message} {...register('origin_address')} />
        <Input containerClassName="sm:col-span-6" label="Destination" required placeholder="Final delivery address" error={errors.destination_address?.message} {...register('destination_address')} />
        <details className="group rounded-lg border border-line sm:col-span-6" open={Boolean(errors.origin_latitude || errors.origin_longitude || errors.destination_latitude || errors.destination_longitude) || undefined}>
          <summary className="flex cursor-pointer list-none items-center justify-between px-3 py-2 text-[13px] font-medium text-ink-muted hover:text-ink">
            Map coordinates <span className="font-normal text-ink-faint">optional · used for the map and route alerts</span>
          </summary>
          <div className="grid gap-3 border-t border-line p-3 sm:grid-cols-4">
            <Input label="Origin latitude" inputMode="decimal" placeholder="33.5731" error={errors.origin_latitude?.message} {...register('origin_latitude')} />
            <Input label="Origin longitude" inputMode="decimal" placeholder="-7.5898" error={errors.origin_longitude?.message} {...register('origin_longitude')} />
            <Input label="Destination latitude" inputMode="decimal" error={errors.destination_latitude?.message} {...register('destination_latitude')} />
            <Input label="Destination longitude" inputMode="decimal" error={errors.destination_longitude?.message} {...register('destination_longitude')} />
          </div>
        </details>
        <Input containerClassName="sm:col-span-3" label="Planned departure" type="datetime-local" error={errors.planned_departure_at?.message} {...register('planned_departure_at')} />
        <Input containerClassName="sm:col-span-3" label="Expected arrival" type="datetime-local" error={errors.expected_arrival_at?.message} {...register('expected_arrival_at')} />
        <Input containerClassName="sm:col-span-3" label="Cargo weight (kg)" type="number" step="0.01" hint={orderIds.length ? `Recomputed from linked orders (${selectedWeight.toLocaleString()} kg).` : undefined} error={errors.cargo_weight_kg?.message} {...register('cargo_weight_kg')} />
        <Input containerClassName="sm:col-span-3" label="Planned distance (km)" type="number" step="0.1" error={errors.planned_distance_km?.message} {...register('planned_distance_km')} />
        <div className="sm:col-span-6"><Textarea label="Notes" {...register('notes')} /></div>

        {!trip && (
          <>
            <fieldset className="sm:col-span-6">
              <legend className="mb-2 text-[13px] font-semibold">Confirmed orders to carry</legend>
              {plannable.data?.data.length ? (
                <ul className="max-h-56 divide-y divide-line overflow-y-auto rounded-xl border border-line">
                  {plannable.data.data.map((o) => {
                    const on = orderIds.includes(o.id);
                    return (
                      <li key={o.id}>
                        <label className={cn('flex cursor-pointer items-center gap-3 px-3 py-2 text-sm', on && 'bg-brand-soft/50')}>
                          <input type="checkbox" className="h-4 w-4 accent-[var(--brand)]" checked={on} onChange={() => setOrderIds((ids) => (on ? ids.filter((x) => x !== o.id) : [...ids, o.id]))} />
                          <span className="font-semibold">{o.reference}</span>
                          <span className="min-w-0 flex-1 truncate text-ink-muted">{o.customer?.name} · {o.delivery_address}</span>
                          <span className="tabular text-xs">{o.cargo_weight_kg.toLocaleString()} kg</span>
                        </label>
                      </li>
                    );
                  })}
                </ul>
              ) : <p className="text-xs text-ink-faint">No confirmed orders waiting. You can add orders later.</p>}
            </fieldset>
            <div className="sm:col-span-6"><Checkbox label="Schedule now" description="Scheduled trips appear on the dispatch board and can be assigned. Leave unticked to save a draft." {...register('schedule')} /></div>
          </>
        )}
      </form>
    </Modal>
  );
}
