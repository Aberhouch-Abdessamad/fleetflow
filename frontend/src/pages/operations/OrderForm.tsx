import { useEffect, useMemo, useState } from 'react';
import { useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Plus, Trash2 } from 'lucide-react';
import { useCustomer, useCustomers, useSaveOrder } from '@/api/operations';
import { Button } from '@/components/ui/Button';
import { Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import type { Order } from '@/types/models';

const optNum = z.union([z.literal(''), z.coerce.number()]).transform((v) => (v === '' ? null : v));

const schema = z.object({
  customer_id: z.string().min(1, 'Select a customer'),
  delivery_address_id: z.string(),
  pickup_address: z.string().trim().min(1, 'Required').max(255),
  delivery_address: z.string().trim().min(1, 'Required').max(255),
  delivery_latitude: optNum,
  delivery_longitude: optNum,
  delivery_contact_name: z.string().max(150),
  delivery_contact_phone: z.string().max(40),
  package_description: z.string().max(500),
  cargo_weight_kg: z.coerce.number().min(0).max(100000),
  quantity: z.coerce.number().int().min(1),
  requested_delivery_date: z.string(),
  priority: z.enum(['LOW', 'NORMAL', 'HIGH', 'URGENT']),
  special_instructions: z.string().max(2000),
  items: z.array(z.object({
    description: z.string().trim().min(1, 'Required'),
    sku: z.string(),
    quantity: z.coerce.number().int().min(1),
    unit_weight_kg: z.coerce.number().min(0),
  })),
});
type In = z.input<typeof schema>;
type Out = z.output<typeof schema>;

export function OrderForm({ order, onClose, onSaved, defaultPickup }: { order: Order | null; onClose: () => void; onSaved?: (o: Order) => void; defaultPickup?: string }) {
  const save = useSaveOrder();
  const toast = useToast();
  const [customerSearch, setCustomerSearch] = useState('');
  const customers = useCustomers({ per_page: 50, sort: 'name', is_active: 1, search: customerSearch });

  const { register, handleSubmit, setError, watch, setValue, control, formState: { errors } } = useForm<In, unknown, Out>({
    resolver: zodResolver(schema),
    defaultValues: {
      customer_id: order?.customer?.id.toString() ?? '',
      delivery_address_id: order?.delivery_address_id?.toString() ?? '',
      pickup_address: order?.pickup_address ?? defaultPickup ?? '',
      delivery_address: order?.delivery_address ?? '',
      delivery_latitude: order?.delivery_latitude?.toString() ?? '',
      delivery_longitude: order?.delivery_longitude?.toString() ?? '',
      delivery_contact_name: order?.delivery_contact_name ?? '',
      delivery_contact_phone: order?.delivery_contact_phone ?? '',
      package_description: order?.package_description ?? '',
      cargo_weight_kg: order?.cargo_weight_kg ?? 0,
      quantity: order?.quantity ?? 1,
      requested_delivery_date: order?.requested_delivery_date ?? '',
      priority: order?.priority ?? 'NORMAL',
      special_instructions: order?.special_instructions ?? '',
      items: order?.items?.map((i) => ({ description: i.description, sku: i.sku ?? '', quantity: i.quantity, unit_weight_kg: i.unit_weight_kg })) ?? [],
    },
  });
  const items = useFieldArray({ control, name: 'items' });
  const customerId = Number(watch('customer_id')) || null;
  const customer = useCustomer(customerId);
  const addressId = watch('delivery_address_id');
  const watchedItems = watch('items');
  const itemWeight = useMemo(() => watchedItems.reduce((sum, i) => sum + Number(i.quantity || 0) * Number(i.unit_weight_kg || 0), 0), [watchedItems]);

  // Picking a saved address fills (and snapshots) the delivery fields.
  useEffect(() => {
    const a = customer.data?.addresses?.find((x) => String(x.id) === addressId);
    if (!a) return;
    setValue('delivery_address', a.full_address);
    setValue('delivery_latitude', a.latitude?.toString() ?? '');
    setValue('delivery_longitude', a.longitude?.toString() ?? '');
    setValue('delivery_contact_name', a.contact_name ?? '');
    setValue('delivery_contact_phone', a.contact_phone ?? '');
  }, [addressId, customer.data, setValue]);

  const onSubmit = handleSubmit(async (v) => {
    const o = (s: string) => s || null;
    try {
      const saved = await save.mutateAsync({
        ...(order ? { id: order.id } : {}),
        input: {
          customer_id: Number(v.customer_id),
          delivery_address_id: v.delivery_address_id ? Number(v.delivery_address_id) : null,
          pickup_address: v.pickup_address,
          delivery_address: v.delivery_address,
          delivery_latitude: v.delivery_latitude,
          delivery_longitude: v.delivery_longitude,
          delivery_contact_name: o(v.delivery_contact_name),
          delivery_contact_phone: o(v.delivery_contact_phone),
          package_description: o(v.package_description),
          cargo_weight_kg: v.cargo_weight_kg,
          quantity: v.quantity,
          requested_delivery_date: o(v.requested_delivery_date),
          priority: v.priority,
          special_instructions: o(v.special_instructions),
          ...(v.items.length ? { items: v.items.map((i) => ({ ...i, sku: i.sku || null })) } : {}),
        },
      });
      toast.success(order ? 'Order updated' : `Order ${saved.reference} created`);
      onSaved?.(saved);
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  const customerOptions = useMemo(() => {
    const list = (customers.data?.data ?? []).map((c) => ({ value: c.id, label: c.company_name ? `${c.name} (${c.company_name})` : c.name }));
    if (order?.customer && !list.some((c) => c.value === order.customer?.id)) list.unshift({ value: order.customer.id, label: order.customer.name });
    return list;
  }, [customers.data, order]);

  return (
    <Modal open onClose={onClose} locked={save.isPending} size="lg" title={order ? `Edit ${order.reference}` : 'New order'}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="order-form" loading={save.isPending}>{order ? 'Save changes' : 'Create order'}</Button></>}>
      <form id="order-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <div className="grid gap-2 sm:col-span-2 sm:grid-cols-2">
          <Input label="Find customer" placeholder="Type to search…" value={customerSearch} onChange={(e) => setCustomerSearch(e.target.value)} />
          <Select label="Customer" required placeholder="Select…" options={customerOptions} error={errors.customer_id?.message} {...register('customer_id')} />
        </div>
        <Select containerClassName="sm:col-span-2" label="Saved delivery address" placeholder={customerId ? 'Enter manually' : 'Select a customer first'} disabled={!customerId}
          options={(customer.data?.addresses ?? []).map((a) => ({ value: a.id, label: `${a.label} — ${a.full_address}` }))} {...register('delivery_address_id')} />
        <Input containerClassName="sm:col-span-2" label="Pickup address" required error={errors.pickup_address?.message} {...register('pickup_address')} />
        <Input containerClassName="sm:col-span-2" label="Delivery address" required error={errors.delivery_address?.message} {...register('delivery_address')} />
        <Input label="Delivery latitude" inputMode="decimal" error={errors.delivery_latitude?.message} {...register('delivery_latitude')} />
        <Input label="Delivery longitude" inputMode="decimal" error={errors.delivery_longitude?.message} {...register('delivery_longitude')} />
        <Input label="Recipient name" {...register('delivery_contact_name')} />
        <Input label="Recipient phone" {...register('delivery_contact_phone')} />
        <Input label="Requested delivery date" type="date" error={errors.requested_delivery_date?.message} {...register('requested_delivery_date')} />
        <Select label="Priority" options={['LOW', 'NORMAL', 'HIGH', 'URGENT'].map((p) => ({ value: p, label: p.charAt(0) + p.slice(1).toLowerCase() }))} {...register('priority')} />
        <Input containerClassName="sm:col-span-2" label="Package description" {...register('package_description')} />

        <fieldset className="sm:col-span-2">
          <div className="mb-2 flex items-center justify-between">
            <legend className="text-[13px] font-semibold">Items</legend>
            <Button size="sm" variant="secondary" icon={<Plus className="h-3.5 w-3.5" />} onClick={() => items.append({ description: '', sku: '', quantity: 1, unit_weight_kg: 0 })}>Add item</Button>
          </div>
          {items.fields.length === 0 ? (
            <p className="text-xs text-ink-faint">No line items — enter the total weight and quantity below.</p>
          ) : (
            <div className="space-y-2">
              {items.fields.map((f, i) => (
                <div key={f.id} className="grid grid-cols-[1fr_90px_80px_100px_auto] items-start gap-2">
                  <Input aria-label="Description" placeholder="Description" error={errors.items?.[i]?.description?.message} {...register(`items.${i}.description`)} />
                  <Input aria-label="SKU" placeholder="SKU" {...register(`items.${i}.sku`)} />
                  <Input aria-label="Quantity" type="number" min={1} {...register(`items.${i}.quantity`)} />
                  <Input aria-label="Unit weight (kg)" type="number" step="0.01" placeholder="kg/unit" {...register(`items.${i}.unit_weight_kg`)} />
                  <Button variant="ghost" size="icon" aria-label="Remove item" onClick={() => items.remove(i)}><Trash2 className="h-4 w-4" /></Button>
                </div>
              ))}
              <p className="text-xs text-ink-muted">Total from items: <strong>{itemWeight.toLocaleString()} kg</strong> (used as the cargo weight when items carry weights).</p>
            </div>
          )}
        </fieldset>

        <Input label="Cargo weight (kg)" type="number" step="0.01" disabled={itemWeight > 0} error={errors.cargo_weight_kg?.message} {...register('cargo_weight_kg')} />
        <Input label="Quantity" type="number" disabled={items.fields.length > 0} error={errors.quantity?.message} {...register('quantity')} />
        <div className="sm:col-span-2"><Textarea label="Special instructions" {...register('special_instructions')} /></div>
      </form>
    </Modal>
  );
}
