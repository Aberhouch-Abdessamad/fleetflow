import { useState } from 'react';
import { Plus, Receipt } from 'lucide-react';
import { useExpenses } from '@/api/finance';
import { ExpenseForm } from '@/components/domain/ExpenseForm';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { formatDate, formatMoney } from '@/lib/utils';

const TONES = { PENDING: 'warning', APPROVED: 'info', PAID: 'success', REJECTED: 'danger', VOIDED: 'neutral' } as const;

export default function DriverExpensesPage() {
  const { data, isLoading } = useExpenses({ sort: '-expense_date', per_page: 30 });
  const [open, setOpen] = useState(false);

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-semibold">Expenses</h1>
        <Button icon={<Plus className="h-4 w-4" />} onClick={() => setOpen(true)}>New</Button>
      </div>
      <p className="text-sm text-ink-muted">Tolls, parking and other costs you paid during work. Fuel goes under Fuel.</p>
      {isLoading ? <Card><CardSkeleton /></Card> : !data?.data.length ? <Card><EmptyState icon={<Receipt className="h-5 w-5" />} title="No expenses submitted" /></Card> : (
        <ul className="space-y-2">
          {data.data.map((e) => (
            <li key={e.id} className="rounded-xl border border-line bg-surface p-4">
              <div className="flex items-center justify-between gap-2"><span className="font-semibold">{e.reference}</span><DomainStatus status={e.status} tones={TONES} /></div>
              <div className="mt-1 text-sm"><span className="font-semibold">{formatMoney(e.amount, e.currency)}</span> · {e.category?.name}</div>
              <p className="text-sm text-ink-muted">{e.description}</p>
              <div className="text-xs text-ink-faint">{formatDate(e.expense_date)}</div>
              {e.rejection_reason && <p className="mt-1 text-sm text-danger">Rejected: {e.rejection_reason}</p>}
            </li>
          ))}
        </ul>
      )}
      {open && <ExpenseForm showVehicle={false} onClose={() => setOpen(false)} />}
    </div>
  );
}
