import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useFleetOptions, useSaveDriver } from '@/api/fleet';
import { branches } from '@/api/resources';
import { useUsers } from '@/api/users';
import { Button } from '@/components/ui/Button';
import { Input, Select } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import { cn } from '@/lib/utils';
import type { Driver } from '@/types/models';

const schema = z
  .object({
    full_name: z.string().trim().min(1, 'Required').max(150),
    phone: z.string().trim().regex(/^[+0-9 ()\-.]{6,40}$/, 'Enter a valid phone number'),
    email: z.union([z.literal(''), z.string().trim().email('Enter a valid email')]),
    address: z.string().max(255),
    employee_number: z.string().max(40),
    license_number: z.string().trim().min(1, 'Required').max(60),
    license_categories: z.array(z.string()).min(1, 'Select at least one category'),
    license_expiry: z.string().min(1, 'Required'),
    employment_date: z.string(),
    branch_id: z.string(),
    emergency_contact_name: z.string().max(150),
    emergency_contact_phone: z.string().max(40),
    account_mode: z.enum(['none', 'invite', 'link']),
    user_id: z.string(),
  })
  .refine((v) => v.account_mode !== 'invite' || v.email !== '', { path: ['email'], message: 'Email is required to invite the driver' })
  .refine((v) => v.account_mode !== 'link' || v.user_id !== '', { path: ['user_id'], message: 'Select a user' });
type FormValues = z.infer<typeof schema>;

export function DriverForm({ driver, onClose, onSaved }: { driver: Driver | null; onClose: () => void; onSaved?: (d: Driver) => void }) {
  const options = useFleetOptions();
  const branchList = branches.useList({ per_page: 100, sort: 'name' });
  const users = useUsers({ per_page: 100, sort: 'name', status: 'ACTIVE' }, !driver);
  const save = useSaveDriver();
  const toast = useToast();

  const { register, handleSubmit, setError, watch, setValue, formState: { errors } } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      full_name: driver?.full_name ?? '',
      phone: driver?.phone ?? '',
      email: driver?.email ?? '',
      address: driver?.address ?? '',
      employee_number: driver?.employee_number ?? '',
      license_number: driver?.license_number ?? '',
      license_categories: driver?.license_categories ?? [],
      license_expiry: driver?.license_expiry ?? '',
      employment_date: driver?.employment_date ?? '',
      branch_id: driver?.branch?.id.toString() ?? '',
      emergency_contact_name: driver?.emergency_contact_name ?? '',
      emergency_contact_phone: driver?.emergency_contact_phone ?? '',
      account_mode: 'none',
      user_id: '',
    },
  });
  const categories = watch('license_categories');
  const mode = watch('account_mode');

  const onSubmit = handleSubmit(async (v) => {
    const opt = (s: string) => (s === '' ? null : s);
    const input = {
      full_name: v.full_name,
      phone: v.phone,
      email: opt(v.email),
      address: opt(v.address),
      employee_number: opt(v.employee_number),
      license_number: v.license_number,
      license_categories: v.license_categories,
      license_expiry: v.license_expiry,
      employment_date: opt(v.employment_date),
      branch_id: v.branch_id ? Number(v.branch_id) : null,
      emergency_contact_name: opt(v.emergency_contact_name),
      emergency_contact_phone: opt(v.emergency_contact_phone),
      ...(driver ? {} : { account_mode: v.account_mode, user_id: v.user_id ? Number(v.user_id) : null }),
    };
    try {
      const saved = await save.mutateAsync({ ...(driver ? { id: driver.id } : {}), input });
      toast.success(driver ? 'Driver updated' : 'Driver created', driver ? undefined : 'Upload licence and ID, then approve the driver.');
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
      title={driver ? `Edit ${driver.full_name}` : 'Add driver'}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>Cancel</Button>
          <Button type="submit" form="driver-form" loading={save.isPending}>{driver ? 'Save changes' : 'Create driver'}</Button>
        </>
      }
    >
      <form id="driver-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Full name" required error={errors.full_name?.message} {...register('full_name')} />
        <Input label="Employee number" error={errors.employee_number?.message} {...register('employee_number')} />
        <Input label="Phone" type="tel" required error={errors.phone?.message} {...register('phone')} />
        <Input label="Email" type="email" error={errors.email?.message} {...register('email')} />
        <Input containerClassName="sm:col-span-2" label="Address" error={errors.address?.message} {...register('address')} />
        <Input label="Licence number" required className="uppercase" error={errors.license_number?.message} {...register('license_number')} />
        <Input label="Licence expiry" type="date" required error={errors.license_expiry?.message} {...register('license_expiry')} />
        <fieldset className="sm:col-span-2">
          <legend className="mb-2 text-[13px] font-semibold">Licence categories <span className="text-danger">*</span></legend>
          <div className="flex flex-wrap gap-2">
            {(options.data?.license_categories ?? []).map((c) => {
              const on = categories.includes(c);
              return (
                <button key={c} type="button" aria-pressed={on}
                  onClick={() => setValue('license_categories', on ? categories.filter((x) => x !== c) : [...categories, c], { shouldValidate: true })}
                  className={cn('min-w-11 rounded-lg border px-2.5 py-1 text-xs font-semibold transition', on ? 'border-brand bg-brand text-brand-ink' : 'border-line-strong text-ink-muted hover:border-accent')}>
                  {c}
                </button>
              );
            })}
          </div>
          {errors.license_categories && <p className="mt-1 text-xs text-danger">{errors.license_categories.message}</p>}
        </fieldset>
        <Input label="Employment date" type="date" error={errors.employment_date?.message} {...register('employment_date')} />
        <Select label="Branch" placeholder="None" options={(branchList.data?.data ?? []).map((b) => ({ value: b.id, label: b.name }))} {...register('branch_id')} />
        <Input label="Emergency contact" error={errors.emergency_contact_name?.message} {...register('emergency_contact_name')} />
        <Input label="Emergency phone" type="tel" error={errors.emergency_contact_phone?.message} {...register('emergency_contact_phone')} />
        {!driver && (
          <>
            <Select
              containerClassName="sm:col-span-2"
              label="Driver portal account"
              options={[
                { value: 'none', label: 'No portal account for now' },
                { value: 'invite', label: 'Invite by email (creates a driver login)' },
                { value: 'link', label: 'Link an existing user' },
              ]}
              {...register('account_mode')}
            />
            {mode === 'link' && (
              <Select containerClassName="sm:col-span-2" label="User" placeholder="Select…" options={(users.data?.data ?? []).map((u) => ({ value: u.id, label: `${u.name} (${u.email})` }))} error={errors.user_id?.message} {...register('user_id')} />
            )}
          </>
        )}
      </form>
    </Modal>
  );
}
