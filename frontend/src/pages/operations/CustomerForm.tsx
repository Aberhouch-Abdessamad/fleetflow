import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useSaveCustomer } from '@/api/operations';
import { Button } from '@/components/ui/Button';
import { Checkbox, Input, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import type { Customer } from '@/types/models';

const schema = z.object({
  name: z.string().trim().min(1, 'Required').max(150),
  company_name: z.string().max(150),
  email: z.union([z.literal(''), z.string().trim().email('Enter a valid email')]),
  phone: z.string().max(40),
  billing_address: z.string().max(255),
  notes: z.string().max(2000),
  is_active: z.boolean(),
});
type FormValues = z.infer<typeof schema>;

export function CustomerForm({ customer, onClose, onSaved }: { customer: Customer | null; onClose: () => void; onSaved?: (c: Customer) => void }) {
  const save = useSaveCustomer();
  const toast = useToast();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: customer?.name ?? '', company_name: customer?.company_name ?? '', email: customer?.email ?? '', phone: customer?.phone ?? '',
      billing_address: customer?.billing_address ?? '', notes: customer?.notes ?? '', is_active: customer?.is_active ?? true,
    },
  });

  const onSubmit = handleSubmit(async (v) => {
    const o = (s: string) => s || null;
    try {
      const saved = await save.mutateAsync({
        ...(customer ? { id: customer.id } : {}),
        input: { ...v, company_name: o(v.company_name), email: o(v.email), phone: o(v.phone), billing_address: o(v.billing_address), notes: o(v.notes) },
      });
      toast.success(customer ? 'Customer updated' : 'Customer created');
      onSaved?.(saved);
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  return (
    <Modal open onClose={onClose} locked={save.isPending} title={customer ? `Edit ${customer.name}` : 'New customer'}
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="customer-form" loading={save.isPending}>Save</Button></>}>
      <form id="customer-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Contact name" required error={errors.name?.message} {...register('name')} />
        <Input label="Company" error={errors.company_name?.message} {...register('company_name')} />
        <Input label="Email" type="email" hint="Receives order status updates." error={errors.email?.message} {...register('email')} />
        <Input label="Phone" type="tel" error={errors.phone?.message} {...register('phone')} />
        <Input containerClassName="sm:col-span-2" label="Billing address" error={errors.billing_address?.message} {...register('billing_address')} />
        <div className="sm:col-span-2"><Textarea label="Notes" error={errors.notes?.message} {...register('notes')} /></div>
        <Checkbox label="Active" {...register('is_active')} />
      </form>
    </Modal>
  );
}
