import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { AlertCircle, Plus, Trash2 } from 'lucide-react';
import { useCreatePortalOrder, usePortalAddresses } from '@/api/portal';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { Input, Select, Textarea } from '@/components/ui/Form';
import { PageHeader } from '@/components/ui/Page';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import type { CustomerAddress } from '@/types/models';

type Item = { description: string; sku: string; quantity: string };
const OTHER = 'other';

function AddressPicker({ label, addresses, value, onChange, text, onText, error }: {
  label: string; addresses: CustomerAddress[]; value: string; onChange: (v: string) => void; text: string; onText: (v: string) => void; error?: string | undefined;
}) {
  return (
    <div className="space-y-3">
      {addresses.length > 0 && (
        <Select label={label} value={value} onChange={(e) => onChange(e.target.value)}
          options={[...addresses.map((a) => ({ value: String(a.id), label: `${a.label} — ${a.full_address}` })), { value: OTHER, label: 'Another address…' }]} />
      )}
      {(value === OTHER || addresses.length === 0) && (
        <Input label={addresses.length ? `${label} (full address)` : label} required placeholder="Street, number, city" value={text} onChange={(e) => onText(e.target.value)} error={error} />
      )}
    </div>
  );
}

export default function PortalNewOrderPage() {
  const navigate = useNavigate();
  const toast = useToast();
  const addresses = usePortalAddresses();
  const create = useCreatePortalOrder();
  const list = addresses.data ?? [];
  const [v, setV] = useState({
    pickup_id: '', pickup: '', delivery_id: OTHER, delivery: '', contact_name: '', contact_phone: '',
    package_description: '', cargo_weight_kg: '', quantity: '1', requested_delivery_date: '', special_instructions: '',
  });
  const [items, setItems] = useState<Item[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [formError, setFormError] = useState<string>();

  // Default: collect from the customer's default address.
  useEffect(() => {
    if (!addresses.data) return;
    const def = addresses.data.find((a) => a.is_default) ?? addresses.data[0];
    setV((s) => ({ ...s, pickup_id: s.pickup_id || (def ? String(def.id) : OTHER) }));
  }, [addresses.data]);

  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });
  const today = new Date().toISOString().slice(0, 10);

  const submit = async () => {
    setErrors({});
    setFormError(undefined);
    const pickupSaved = v.pickup_id && v.pickup_id !== OTHER;
    const deliverySaved = v.delivery_id && v.delivery_id !== OTHER && list.length > 0;
    try {
      const order = await create.mutateAsync({
        ...(pickupSaved ? { pickup_address_id: Number(v.pickup_id) } : { pickup_address: v.pickup }),
        ...(deliverySaved ? { delivery_address_id: Number(v.delivery_id) } : { delivery_address: v.delivery }),
        delivery_contact_name: v.contact_name || null,
        delivery_contact_phone: v.contact_phone || null,
        package_description: v.package_description,
        cargo_weight_kg: Number(v.cargo_weight_kg),
        quantity: Number(v.quantity),
        requested_delivery_date: v.requested_delivery_date || null,
        special_instructions: v.special_instructions || null,
        items: items.filter((i) => i.description.trim()).map((i) => ({ description: i.description, sku: i.sku || null, quantity: Number(i.quantity) || 1 })),
      });
      toast.success(`Order ${order.reference} placed`, 'We will confirm it shortly.');
      navigate(`/portal/orders/${order.id}`, { replace: true });
    } catch (e) {
      if (isApiError(e)) {
        setFormError(Object.keys(e.errors ?? {}).length ? 'Please check the highlighted fields.' : e.message);
        setErrors(Object.fromEntries(Object.entries(e.errors ?? {}).map(([k, m]) => [k, m[0] ?? ''])));
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } else setFormError('Could not place the order. Check your connection and try again.');
    }
  };

  const ready = v.package_description.trim().length >= 3 && Number(v.cargo_weight_kg) > 0 && Number(v.quantity) >= 1
    && (v.pickup_id && v.pickup_id !== OTHER ? true : v.pickup.trim() !== '')
    && (v.delivery_id !== OTHER && list.length > 0 ? true : v.delivery.trim() !== '');

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Orders', to: '/portal/orders' }, { label: 'New order' }]} title="New order"
        description="Tell us what to collect and where it should go. We confirm every order before scheduling it." />

      {formError && (
        <div role="alert" className="mb-6 flex items-start gap-2.5 rounded-lg border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" /><span>{formError}</span>
        </div>
      )}

      <div className="grid items-start gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card>
            <CardHeader title="Collection & delivery" description={list.length === 0 ? <>Save addresses you use often in <Link to="/portal/addresses" className="text-brand hover:underline">Addresses</Link>.</> : undefined} />
            <CardBody className="space-y-5">
              <AddressPicker label="Collect from" addresses={list} value={v.pickup_id} onChange={(x) => setV({ ...v, pickup_id: x })} text={v.pickup} onText={(x) => setV({ ...v, pickup: x })} error={errors.pickup_address ?? errors.pickup_address_id} />
              <AddressPicker label="Deliver to" addresses={list} value={v.delivery_id} onChange={(x) => setV({ ...v, delivery_id: x })} text={v.delivery} onText={(x) => setV({ ...v, delivery: x })} error={errors.delivery_address ?? errors.delivery_address_id} />
              <div className="grid gap-4 sm:grid-cols-2">
                <Input label="Recipient name" placeholder="Who receives the goods" value={v.contact_name} onChange={set('contact_name')} error={errors.delivery_contact_name} />
                <Input label="Recipient phone" type="tel" value={v.contact_phone} onChange={set('contact_phone')} error={errors.delivery_contact_phone} />
              </div>
            </CardBody>
          </Card>

          <Card>
            <CardHeader title="What we are carrying" />
            <CardBody className="space-y-4">
              <Input label="Contents" required placeholder="e.g. 20 cartons of groceries" value={v.package_description} onChange={set('package_description')} error={errors.package_description} />
              <div className="grid gap-4 sm:grid-cols-2">
                <Input label="Total weight (kg)" required type="number" inputMode="decimal" min={0} step="0.1" value={v.cargo_weight_kg} onChange={set('cargo_weight_kg')} error={errors.cargo_weight_kg} />
                <Input label="Number of packages" required type="number" min={1} value={v.quantity} onChange={set('quantity')} error={errors.quantity} />
              </div>
              <div>
                <div className="mb-2 flex items-center justify-between">
                  <span className="text-[13px] font-medium text-ink">Item list <span className="font-normal text-ink-faint">(optional)</span></span>
                  <Button size="sm" variant="secondary" icon={<Plus className="h-4 w-4" />} onClick={() => setItems((x) => [...x, { description: '', sku: '', quantity: '1' }])}>Add item</Button>
                </div>
                {items.length > 0 && (
                  <ul className="space-y-2">
                    {items.map((it, i) => (
                      <li key={i} className="grid grid-cols-[1fr_110px_80px_auto] items-end gap-2">
                        <Input aria-label="Item description" placeholder="Description" value={it.description} onChange={(e) => setItems((x) => x.map((y, n) => (n === i ? { ...y, description: e.target.value } : y)))} />
                        <Input aria-label="Reference" placeholder="Ref / SKU" value={it.sku} onChange={(e) => setItems((x) => x.map((y, n) => (n === i ? { ...y, sku: e.target.value } : y)))} />
                        <Input aria-label="Quantity" type="number" min={1} value={it.quantity} onChange={(e) => setItems((x) => x.map((y, n) => (n === i ? { ...y, quantity: e.target.value } : y)))} />
                        <Button variant="ghost" size="icon" aria-label="Remove item" onClick={() => setItems((x) => x.filter((_, n) => n !== i))}><Trash2 className="h-4 w-4" /></Button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </CardBody>
          </Card>
        </div>

        <div className="space-y-6 lg:sticky lg:top-20">
          <Card>
            <CardHeader title="Timing & notes" />
            <CardBody className="space-y-4">
              <Input label="Preferred delivery date" type="date" min={today} hint="Optional. We confirm the actual date." value={v.requested_delivery_date} onChange={set('requested_delivery_date')} error={errors.requested_delivery_date} />
              <Textarea label="Instructions" rows={4} placeholder="Opening hours, access codes, handling…" value={v.special_instructions} onChange={set('special_instructions')} error={errors.special_instructions} />
            </CardBody>
          </Card>
          <div className="flex gap-3">
            <Button variant="secondary" className="flex-1" onClick={() => navigate('/portal/orders')}>Cancel</Button>
            <Button className="flex-1" loading={create.isPending} disabled={!ready} onClick={() => void submit()}>Place order</Button>
          </div>
        </div>
      </div>
    </>
  );
}
