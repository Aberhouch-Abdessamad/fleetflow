import { useState } from 'react';
import { Paperclip, X } from 'lucide-react';
import { useExpenseAction, useExpenseCategories, useSubmitExpense } from '@/api/finance';
import { useVehicles } from '@/api/fleet';
import { Button } from '@/components/ui/Button';
import { Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { PAYMENT_METHODS, type Expense } from '@/types/models';

type Mode = 'create' | 'edit' | 'correct';

export function ExpenseForm({ mode = 'create', expense, showVehicle = true, onClose, onSaved }: {
  mode?: Mode;
  expense?: Expense;
  showVehicle?: boolean;
  onClose: () => void;
  onSaved?: (e: Expense) => void;
}) {
  const categories = useExpenseCategories();
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' }, showVehicle);
  const create = useSubmitExpense();
  const action = useExpenseAction(expense?.id ?? 0);
  const toast = useToast();
  const [v, setV] = useState({
    expense_category_id: expense?.category?.id.toString() ?? '',
    amount: expense?.amount.toString() ?? '',
    expense_date: expense?.expense_date ?? new Date().toISOString().slice(0, 10),
    description: expense?.description ?? '',
    vendor: expense?.vendor ?? '',
    invoice_number: expense?.invoice_number ?? '',
    payment_method: expense?.payment_method ?? '',
    vehicle_id: expense?.vehicle?.id.toString() ?? '',
  });
  const [reason, setReason] = useState('');
  const [receipts, setReceipts] = useState<File[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string>();
  const pending = create.isPending || action.isPending;
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });

  const send = async () => {
    setErrors({});
    setError(undefined);
    const input: Record<string, unknown> = {
      expense_category_id: Number(v.expense_category_id), amount: Number(v.amount), expense_date: v.expense_date,
      description: v.description, vendor: v.vendor || null, invoice_number: v.invoice_number || null,
      payment_method: v.payment_method || null, ...(showVehicle ? { vehicle_id: v.vehicle_id ? Number(v.vehicle_id) : null } : {}),
    };
    try {
      let saved: Expense;
      if (mode === 'create') {
        const form = new FormData();
        Object.entries(input).forEach(([k, val]) => { if (val !== null && val !== '') form.append(k, String(val)); });
        receipts.forEach((f) => form.append('receipts[]', f));
        saved = await create.mutateAsync(form);
      } else if (mode === 'edit') {
        saved = await action.mutateAsync({ action: 'update', input });
      } else {
        saved = await action.mutateAsync({ action: 'correct', input, reason });
      }
      toast.success(mode === 'correct' ? `Correction ${saved.reference} created` : mode === 'edit' ? 'Expense updated' : `Expense ${saved.reference} submitted`);
      onSaved?.(saved);
      onClose();
    } catch (e) {
      if (isApiError(e)) {
        setError(e.message);
        setErrors(Object.fromEntries(Object.entries(e.errors ?? {}).map(([k, m]) => [k.replace(/\.\d+$/, ''), m[0] ?? ''])));
      } else setError('Save failed');
    }
  };

  const title = mode === 'create' ? 'New expense' : mode === 'edit' ? `Edit ${expense?.reference}` : `Correct ${expense?.reference}`;
  const description = mode === 'correct' ? 'The original is voided and kept for audit. The correction needs a fresh approval.' : mode === 'create' ? 'Submitted expenses need approval by someone else.' : undefined;

  return (
    <Modal open onClose={onClose} locked={pending} title={title} description={description} size="lg"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={pending} disabled={!v.expense_category_id || !v.amount || v.description.trim().length < 3 || (mode === 'correct' && reason.trim().length < 3)} onClick={() => void send()}>{mode === 'correct' ? 'Void & correct' : 'Save'}</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        <Select label="Category" required placeholder="Select…" value={v.expense_category_id} onChange={set('expense_category_id')} error={errors.expense_category_id}
          options={(categories.data ?? []).filter((c) => c.code !== 'FUEL' || mode !== 'create').map((c) => ({ value: c.id, label: c.name }))} />
        <Input label="Amount" type="number" inputMode="decimal" step="0.01" required value={v.amount} onChange={set('amount')} error={errors.amount} />
        <Input label="Date" type="date" required value={v.expense_date} onChange={set('expense_date')} error={errors.expense_date} />
        <Select label="Payment method" placeholder="Not specified" value={v.payment_method} onChange={set('payment_method')} options={PAYMENT_METHODS} />
        <Textarea containerClassName="sm:col-span-2" label="Description" required rows={2} value={v.description} onChange={set('description')} error={errors.description} />
        <Input label="Vendor" value={v.vendor} onChange={set('vendor')} />
        <Input label="Invoice number" value={v.invoice_number} onChange={set('invoice_number')} />
        {showVehicle && (
          <Select containerClassName="sm:col-span-2" label="Vehicle" placeholder="Not vehicle-related" value={v.vehicle_id} onChange={set('vehicle_id')}
            options={(vehicles.data?.data ?? []).map((x) => ({ value: x.id, label: `${x.registration_number} · ${x.name}` }))} />
        )}
        {mode === 'create' && (
          <div className="sm:col-span-2">
            <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-line px-3 py-2 text-sm font-medium hover:bg-surface-muted">
              <Paperclip className="h-4 w-4" /> Attach receipts
              <input type="file" accept="image/*,application/pdf" multiple className="sr-only" onChange={(e) => setReceipts((r) => [...r, ...Array.from(e.target.files ?? [])].slice(0, 6))} />
            </label>
            {receipts.length > 0 && <ul className="mt-2 flex flex-wrap gap-2 text-xs">{receipts.map((f, i) => <li key={i} className="inline-flex items-center gap-1 rounded-lg bg-surface-sunken px-2 py-1">{f.name}<button type="button" aria-label={`Remove ${f.name}`} onClick={() => setReceipts((r) => r.filter((_, n) => n !== i))}><X className="h-3 w-3" /></button></li>)}</ul>}
          </div>
        )}
        {mode === 'correct' && <Textarea containerClassName="sm:col-span-2" label="Reason for correction" required rows={2} value={reason} onChange={(e) => setReason(e.target.value)} error={errors.reason} />}
        {error && <p className="text-sm text-danger sm:col-span-2">{error}</p>}
      </div>
    </Modal>
  );
}
