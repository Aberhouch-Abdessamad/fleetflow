import { useState } from 'react';
import { Camera, X } from 'lucide-react';
import { useSubmitFuel } from '@/api/finance';
import { useFleetOptions, useVehicles } from '@/api/fleet';
import { Button } from '@/components/ui/Button';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatNumber, humanize } from '@/lib/utils';
import { PAYMENT_METHODS, type FuelRecord } from '@/types/models';

/**
 * Fuel fill form. Drivers submit from their running/recent trip (the vehicle
 * is resolved by the server); back-office users choose the vehicle.
 */
export function FuelForm({ asDriver = false, defaultVehicleId, vehicleLabel, onClose, onSaved }: {
  asDriver?: boolean;
  defaultVehicleId?: number;
  vehicleLabel?: string;
  onClose: () => void;
  onSaved?: (r: FuelRecord) => void;
}) {
  const submit = useSubmitFuel(asDriver);
  const options = useFleetOptions();
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' }, !asDriver);
  const toast = useToast();
  const [v, setV] = useState({
    vehicle_id: defaultVehicleId?.toString() ?? '', quantity_l: '', unit_price: '', odometer: '', fuel_type: '',
    station: '', payment_method: 'FUEL_CARD', full_tank: true, filled_at: '', notes: '',
  });
  const [receipts, setReceipts] = useState<File[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string>();

  const total = Number(v.quantity_l) * Number(v.unit_price);
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });

  const send = async () => {
    setErrors({});
    setError(undefined);
    const form = new FormData();
    Object.entries(v).forEach(([k, val]) => {
      if (k === 'vehicle_id' && asDriver) return;
      if (typeof val === 'boolean') form.append(k, val ? '1' : '0');
      else if (val !== '') form.append(k, k === 'filled_at' ? new Date(val).toISOString() : val);
    });
    receipts.forEach((f) => form.append('receipts[]', f));
    try {
      const r = await submit.mutateAsync(form);
      toast.success(`Fuel record ${r.reference} submitted for review`);
      onSaved?.(r);
      onClose();
    } catch (e) {
      if (isApiError(e)) {
        setError(e.message);
        setErrors(Object.fromEntries(Object.entries(e.errors ?? {}).map(([k, m]) => [k.replace(/\.\d+$/, ''), m[0] ?? ''])));
      } else setError('Submission failed');
    }
  };

  return (
    <Modal open onClose={onClose} locked={submit.isPending} title="Record fuel" size="lg"
      description={asDriver ? `Recorded against ${vehicleLabel ?? 'the vehicle on your current or last trip'}.` : 'Back-office entry. The record still needs review by someone else.'}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={submit.isPending} disabled={!v.quantity_l || !v.unit_price || !v.odometer || (!asDriver && !v.vehicle_id)} onClick={() => void send()}>Submit</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        {!asDriver && (
          <Select containerClassName="sm:col-span-2" label="Vehicle" required placeholder="Select…" value={v.vehicle_id} onChange={set('vehicle_id')} error={errors.vehicle_id}
            options={(vehicles.data?.data ?? []).map((x) => ({ value: x.id, label: `${x.registration_number} · ${x.name}` }))} />
        )}
        <Input label="Litres" type="number" inputMode="decimal" step="0.01" required value={v.quantity_l} onChange={set('quantity_l')} error={errors.quantity_l} />
        <Input label="Price per litre" type="number" inputMode="decimal" step="0.001" required value={v.unit_price} onChange={set('unit_price')} error={errors.unit_price} />
        <Input label="Odometer (km)" type="number" inputMode="numeric" required value={v.odometer} onChange={set('odometer')} error={errors.odometer} />
        <Select label="Payment" value={v.payment_method} onChange={set('payment_method')} options={PAYMENT_METHODS} error={errors.payment_method} />
        <Select label="Fuel type" placeholder="Vehicle default" value={v.fuel_type} onChange={set('fuel_type')} options={(options.data?.fuel_types ?? []).map((f) => ({ value: f, label: humanize(f.toLowerCase()) }))} />
        <Input label="Station" value={v.station} onChange={set('station')} error={errors.station} />
        <Input label="Filled at" type="datetime-local" hint="Leave empty for now." value={v.filled_at} onChange={set('filled_at')} error={errors.filled_at} />
        <div className="flex items-end pb-2"><Checkbox label="Filled to full tank" checked={v.full_tank} onChange={(e) => setV({ ...v, full_tank: e.target.checked })} /></div>
        <Textarea containerClassName="sm:col-span-2" label="Notes" rows={2} value={v.notes} onChange={set('notes')} />
        <div className="sm:col-span-2">
          <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-line px-3 py-2 text-sm font-medium hover:bg-surface-muted">
            <Camera className="h-4 w-4" /> {asDriver ? 'Receipt photo (required)' : 'Attach receipt'}
            <input type="file" accept="image/*,application/pdf" capture="environment" multiple className="sr-only" onChange={(e) => setReceipts((r) => [...r, ...Array.from(e.target.files ?? [])].slice(0, 4))} />
          </label>
          {receipts.length > 0 && (
            <ul className="mt-2 flex flex-wrap gap-2 text-xs">
              {receipts.map((f, i) => <li key={i} className="inline-flex items-center gap-1 rounded-lg bg-surface-sunken px-2 py-1">{f.name}<button type="button" aria-label={`Remove ${f.name}`} onClick={() => setReceipts((r) => r.filter((_, n) => n !== i))}><X className="h-3 w-3" /></button></li>)}
            </ul>
          )}
          {errors.receipts && <p className="mt-1 text-sm text-danger">{errors.receipts}</p>}
        </div>
        {Number.isFinite(total) && total > 0 && <p className="text-sm text-ink-muted sm:col-span-2">Total: <span className="font-semibold text-ink">{formatNumber(total, 2)}</span></p>}
        {error && <p className="text-sm text-danger sm:col-span-2">{error}</p>}
      </div>
    </Modal>
  );
}
