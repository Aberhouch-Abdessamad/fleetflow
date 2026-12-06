import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useFleetOptions, useSaveVehicle } from '@/api/fleet';
import { branches } from '@/api/resources';
import { Button } from '@/components/ui/Button';
import { Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import { humanize } from '@/lib/utils';
import type { Vehicle } from '@/types/models';

const year = new Date().getFullYear();
const schema = z.object({
  registration_number: z.string().trim().min(1, 'Required').max(30),
  name: z.string().trim().min(1, 'Required').max(120),
  vehicle_category_id: z.string().min(1, 'Select a category'),
  brand: z.string().trim().min(1, 'Required').max(80),
  model: z.string().trim().min(1, 'Required').max(80),
  manufacturing_year: z.coerce.number().int().min(1950).max(year + 1),
  vin: z.union([z.literal(''), z.string().trim().toUpperCase().regex(/^[A-HJ-NPR-Z0-9]{17}$/, '17 characters, no I, O or Q')]),
  fuel_type: z.string().min(1, 'Select a fuel type'),
  capacity_kg: z.coerce.number().min(0).max(200000),
  tank_capacity_l: z.union([z.literal(''), z.coerce.number().min(1).max(5000)]),
  capacity_volume_m3: z.union([z.literal(''), z.coerce.number().min(0).max(500)]),
  current_mileage: z.coerce.number().int().min(0).max(5_000_000),
  branch_id: z.string(),
  purchase_date: z.string(),
  notes: z.string().max(2000),
});
type FormIn = z.input<typeof schema>;
type FormOut = z.output<typeof schema>;

export function VehicleForm({ vehicle, onClose, onSaved }: { vehicle: Vehicle | null; onClose: () => void; onSaved?: (v: Vehicle) => void }) {
  const options = useFleetOptions();
  const branchList = branches.useList({ per_page: 100, sort: 'name' });
  const save = useSaveVehicle();
  const toast = useToast();

  const { register, handleSubmit, setError, formState: { errors } } = useForm<FormIn, unknown, FormOut>({
    resolver: zodResolver(schema),
    defaultValues: {
      registration_number: vehicle?.registration_number ?? '',
      name: vehicle?.name ?? '',
      vehicle_category_id: vehicle?.category?.id.toString() ?? '',
      brand: vehicle?.brand ?? '',
      model: vehicle?.model ?? '',
      manufacturing_year: vehicle?.manufacturing_year ?? year,
      vin: vehicle?.vin ?? '',
      fuel_type: vehicle?.fuel_type ?? '',
      capacity_kg: vehicle?.capacity_kg ?? 0,
      tank_capacity_l: vehicle?.tank_capacity_l?.toString() ?? '',
      capacity_volume_m3: vehicle?.capacity_volume_m3?.toString() ?? '',
      current_mileage: vehicle?.current_mileage ?? 0,
      branch_id: vehicle?.branch?.id.toString() ?? '',
      purchase_date: vehicle?.purchase_date ?? '',
      notes: vehicle?.notes ?? '',
    },
  });

  const onSubmit = handleSubmit(async (v) => {
    const input = {
      ...v,
      vehicle_category_id: Number(v.vehicle_category_id),
      vin: v.vin || null,
      capacity_volume_m3: v.capacity_volume_m3 === '' ? null : v.capacity_volume_m3,
      tank_capacity_l: v.tank_capacity_l === '' ? null : v.tank_capacity_l,
      branch_id: v.branch_id ? Number(v.branch_id) : null,
      purchase_date: v.purchase_date || null,
      notes: v.notes || null,
      ...(vehicle ? { current_mileage: undefined } : {}),
    };
    try {
      const saved = await save.mutateAsync({ ...(vehicle ? { id: vehicle.id } : {}), input });
      toast.success(vehicle ? 'Vehicle updated' : 'Vehicle created', vehicle ? undefined : 'Upload its documents, then activate it.');
      onSaved?.(saved);
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  return (
    <Modal
      open
      onClose={onClose}
      locked={save.isPending}
      size="lg"
      title={vehicle ? `Edit ${vehicle.registration_number}` : 'Add vehicle'}
      description={vehicle ? undefined : 'New vehicles start inactive until their mandatory documents are verified.'}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>Cancel</Button>
          <Button type="submit" form="vehicle-form" loading={save.isPending}>{vehicle ? 'Save changes' : 'Create vehicle'}</Button>
        </>
      }
    >
      <form id="vehicle-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-3" noValidate>
        <Input label="Registration number" required className="uppercase" error={errors.registration_number?.message} {...register('registration_number')} />
        <Input containerClassName="sm:col-span-2" label="Vehicle name" required placeholder="e.g. Volvo FH #12" error={errors.name?.message} {...register('name')} />
        <Select
          label="Category"
          required
          placeholder="Select…"
          options={(options.data?.vehicle_categories ?? []).map((c) => ({ value: c.id, label: `${c.name}${c.license_category ? ` · licence ${c.license_category}` : ''}` }))}
          error={errors.vehicle_category_id?.message}
          {...register('vehicle_category_id')}
        />
        <Input label="Brand" required error={errors.brand?.message} {...register('brand')} />
        <Input label="Model" required error={errors.model?.message} {...register('model')} />
        <Input label="Year" type="number" required error={errors.manufacturing_year?.message} {...register('manufacturing_year')} />
        <Input containerClassName="sm:col-span-2" label="VIN" className="uppercase" maxLength={17} error={errors.vin?.message} {...register('vin')} />
        <Select
          label="Fuel type"
          required
          placeholder="Select…"
          options={(options.data?.fuel_types ?? []).map((f) => ({ value: f, label: humanize(f.toLowerCase()) }))}
          error={errors.fuel_type?.message}
          {...register('fuel_type')}
        />
        <Input label="Payload capacity (kg)" type="number" step="0.01" required error={errors.capacity_kg?.message} {...register('capacity_kg')} />
        <Input label="Volume (m³)" type="number" step="0.01" error={errors.capacity_volume_m3?.message} {...register('capacity_volume_m3')} />
        <Input label="Fuel tank (L)" type="number" step="0.01" hint="Used to flag fuel fills above capacity." error={errors.tank_capacity_l?.message} {...register('tank_capacity_l')} />
        <Input
          label="Current mileage (km)"
          type="number"
          disabled={Boolean(vehicle)}
          hint={vehicle ? 'Record new readings in the mileage tab.' : undefined}
          error={errors.current_mileage?.message}
          {...register('current_mileage')}
        />
        <Select label="Branch" placeholder="None" options={(branchList.data?.data ?? []).map((b) => ({ value: b.id, label: b.name }))} error={errors.branch_id?.message} {...register('branch_id')} />
        <Input label="Purchase date" type="date" error={errors.purchase_date?.message} {...register('purchase_date')} />
        <div className="sm:col-span-3">
          <Textarea label="Notes" error={errors.notes?.message} {...register('notes')} />
        </div>
      </form>
    </Modal>
  );
}
