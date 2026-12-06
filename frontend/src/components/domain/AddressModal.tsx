import { useForm } from 'react-hook-form';
import { Button } from '@/components/ui/Button';
import { Checkbox, Input } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import type { CustomerAddress } from '@/types/models';
import { FleetMap, MapClickPicker, Marker, stopIcon } from './FleetMap';

type AddrForm = { label: string; address: string; city: string; country: string; postal_code: string; latitude: string; longitude: string; contact_name: string; contact_phone: string; instructions: string; is_default: boolean };
export type AddressPayload = Partial<Omit<CustomerAddress, 'id' | 'full_address'>>;

/**
 * Create / edit a saved address. Used by staff on the customer page and by
 * customers in the portal. The location can be typed or picked on the map.
 */
export function AddressModal({ address, onClose, onSave, saving }: {
  address: CustomerAddress | null;
  onClose: () => void;
  onSave: (input: AddressPayload) => Promise<unknown>;
  saving: boolean;
}) {
  const toast = useToast();
  const { register, handleSubmit, setError, setValue, watch, formState: { errors } } = useForm<AddrForm>({
    defaultValues: {
      label: address?.label ?? '', address: address?.address ?? '', city: address?.city ?? '', country: address?.country ?? '', postal_code: address?.postal_code ?? '',
      latitude: address?.latitude?.toString() ?? '', longitude: address?.longitude?.toString() ?? '', contact_name: address?.contact_name ?? '',
      contact_phone: address?.contact_phone ?? '', instructions: address?.instructions ?? '', is_default: address?.is_default ?? false,
    },
  });
  const lat = Number(watch('latitude'));
  const lng = Number(watch('longitude'));
  const hasPoint = watch('latitude') !== '' && watch('longitude') !== '' && Number.isFinite(lat) && Number.isFinite(lng);

  const onSubmit = handleSubmit(async (v) => {
    const o = (s: string) => s.trim() || null;
    try {
      await onSave({
        label: v.label, address: v.address, city: o(v.city), country: o(v.country), postal_code: o(v.postal_code),
        latitude: v.latitude ? Number(v.latitude) : null, longitude: v.longitude ? Number(v.longitude) : null,
        contact_name: o(v.contact_name), contact_phone: o(v.contact_phone), instructions: o(v.instructions), is_default: v.is_default,
      });
      toast.success('Address saved');
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, (f, err) => setError(f as keyof AddrForm, err))) toast.apiError(e);
    }
  });

  return (
    <Modal open onClose={onClose} locked={saving} size="lg" title={address ? 'Edit address' : 'New address'}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="addr-form" loading={saving}>Save</Button></>}>
      <form id="addr-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Label" required placeholder="Warehouse, Store #3…" error={errors.label?.message} {...register('label', { required: 'Required' })} />
        <Input label="Postal code" {...register('postal_code')} />
        <Input containerClassName="sm:col-span-2" label="Address" required error={errors.address?.message} {...register('address', { required: 'Required' })} />
        <Input label="City" {...register('city')} />
        <Input label="Country (ISO code)" maxLength={2} className="uppercase" placeholder="MA" error={errors.country?.message} {...register('country')} />
        <div className="sm:col-span-2">
          <span className="mb-1.5 block text-[13px] font-medium text-ink">Location on the map <span className="font-normal text-ink-faint">(optional)</span></span>
          <FleetMap className="h-52 cursor-crosshair" fit={[]} {...(hasPoint ? { center: [lat, lng] as [number, number] } : {})}>
            <MapClickPicker onPick={(la, ln) => { setValue('latitude', la.toFixed(6), { shouldDirty: true }); setValue('longitude', ln.toFixed(6), { shouldDirty: true }); }} />
            {hasPoint && <Marker position={[lat, lng]} icon={stopIcon('★')} />}
          </FleetMap>
          <p className="mt-1.5 text-xs text-ink-faint">{hasPoint ? `Pinned at ${lat.toFixed(5)}, ${lng.toFixed(5)}. Click elsewhere to move it.` : 'Click the exact spot so the driver finds it and you can follow the delivery on the map.'}</p>
          {(errors.latitude || errors.longitude) && <p className="mt-1 text-xs text-danger">{errors.latitude?.message ?? errors.longitude?.message}</p>}
          {hasPoint && <button type="button" className="mt-1 text-xs font-medium text-ink-muted hover:text-ink" onClick={() => { setValue('latitude', ''); setValue('longitude', ''); }}>Remove pin</button>}
        </div>
        <Input label="Contact name" {...register('contact_name')} />
        <Input label="Contact phone" type="tel" {...register('contact_phone')} />
        <Input containerClassName="sm:col-span-2" label="Delivery instructions" placeholder="Opening hours, gate code…" {...register('instructions')} />
        <Checkbox label="Default address" {...register('is_default')} />
      </form>
    </Modal>
  );
}
