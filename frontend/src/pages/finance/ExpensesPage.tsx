import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Banknote, Clock, Plus, Receipt, Wallet } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useExpenseCategories, useExpenseSummary, useExpenses, useSaveExpenseCategory } from '@/api/finance';
import { useCompanySettings } from '@/api/company';
import { ExpenseForm } from '@/components/domain/ExpenseForm';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Input, Select, Switch } from '@/components/ui/Form';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { useListState } from '@/lib/useListState';
import { useTab } from '@/lib/useTab';
import { formatDate, formatMoney } from '@/lib/utils';

export const EXPENSE_TONES = { PENDING: 'warning', APPROVED: 'info', PAID: 'success', REJECTED: 'danger', VOIDED: 'neutral' } as const;

function Categories() {
  const canManage = usePermission(['expenses.approve', 'company.settings.update']);
  const { data } = useExpenseCategories(true);
  const save = useSaveExpenseCategory();
  const toast = useToast();
  const [name, setName] = useState('');

  return (
    <Card>
      <CardHeader title="Expense categories" description="Fuel and maintenance categories are used by automated workflows and stay active." />
      {canManage && (
        <div className="flex gap-2 border-b border-line px-4 py-3">
          <Input containerClassName="max-w-xs flex-1" aria-label="New category" placeholder="New category name" value={name} onChange={(e) => setName(e.target.value)} />
          <Button disabled={name.trim().length < 2} loading={save.isPending} onClick={() => save.mutate({ input: { name: name.trim() } }, { onSuccess: () => { setName(''); toast.success('Category added'); }, onError: (e) => toast.apiError(e) })}>Add</Button>
        </div>
      )}
      <ul className="divide-y divide-line">
        {(data ?? []).map((c) => (
          <li key={c.id} className="flex items-center gap-3 px-5 py-3 text-sm">
            <span className="flex-1 font-medium">{c.name}</span>
            {c.code && <Badge tone="brand">System</Badge>}
            {canManage && <Switch label="Active" checked={c.is_active} disabled={Boolean(c.code)} onChange={(checked) => save.mutate({ id: c.id, input: { is_active: checked } }, { onError: (err) => toast.apiError(err) })} />}
          </li>
        ))}
      </ul>
    </Card>
  );
}

export default function ExpensesPage() {
  const navigate = useNavigate();
  const canViewAll = usePermission(['expenses.view', 'expenses.approve']);
  const canSubmit = usePermission('expenses.submit');
  const settings = useCompanySettings();
  const cur = settings.data?.currency ?? 'USD';
  const [tab, setTab] = useTab(['expenses', 'categories'] as const, 'expenses');
  const list = useListState({ sort: '-expense_date', filters: ['status', 'category_id'] });
  const query = useExpenses(list.params, tab === 'expenses');
  const categories = useExpenseCategories(true);
  const monthStart = new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10);
  const summary = useExpenseSummary({ from: monthStart });
  const [creating, setCreating] = useState(false);

  return (
    <>
      <PageHeader title="Expenses" description="Company spending with approval, payment and an immutable audit trail."
        actions={canSubmit && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New expense</Button>} />

      {canViewAll && summary.data && (
        <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <StatCard tone="brand" label="Spend this month" value={formatMoney(summary.data.spend, cur)} icon={<Wallet className="h-5 w-5" />} hint="Approved and paid" />
          <StatCard label="Awaiting approval" value={summary.data.awaiting_approval} icon={<Clock className="h-5 w-5" />} />
          <StatCard label="Awaiting payment" value={summary.data.awaiting_payment} icon={<Banknote className="h-5 w-5" />} />
          <StatCard label="Top category" value={summary.data.by_category[0]?.name ?? '—'} icon={<Receipt className="h-5 w-5" />} hint={summary.data.by_category[0] ? formatMoney(summary.data.by_category[0].total, cur) : undefined} />
        </div>
      )}

      <Tabs variant="underline" className="mb-6" value={tab} onChange={setTab} items={[{ value: 'expenses', label: 'Expenses' }, { value: 'categories', label: 'Categories' }]} />

      {tab === 'categories' ? <Categories /> : (
        <Card>
          <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Reference, description, vendor…" className="w-72" />
            <Select containerClassName="w-44" aria-label="Status" placeholder="Any status" value={String(list.params.status ?? '')} onChange={(e) => list.setFilter('status', e.target.value)}
              options={Object.keys(EXPENSE_TONES).map((s) => ({ value: s, label: s.charAt(0) + s.slice(1).toLowerCase() }))} />
            <Select containerClassName="w-48" aria-label="Category" placeholder="All categories" value={String(list.params.category_id ?? '')} onChange={(e) => list.setFilter('category_id', e.target.value)}
              options={(categories.data ?? []).map((c) => ({ value: c.id, label: c.name }))} />
          </div>
          <DataTable
            columns={[
              { key: 'ref', header: 'Expense', sortKey: 'reference', cell: (e) => <div><div className="font-semibold">{e.reference}</div><div className="line-clamp-1 max-w-xs text-xs text-ink-faint">{e.description}</div></div> },
              { key: 'cat', header: 'Category', cell: (e) => e.category?.name ?? '—' },
              { key: 'veh', header: 'Vehicle', cell: (e) => e.vehicle?.registration_number ?? '—' },
              { key: 'by', header: 'Submitted by', cell: (e) => e.submitted_by?.name ?? '—' },
              { key: 'date', header: 'Date', sortKey: 'expense_date', cell: (e) => formatDate(e.expense_date) },
              { key: 'amount', header: 'Amount', sortKey: 'amount', cell: (e) => <span className={e.status === 'VOIDED' || e.status === 'REJECTED' ? 'text-ink-faint line-through' : 'font-semibold'}>{formatMoney(e.amount, e.currency)}</span> },
              { key: 'status', header: 'Status', sortKey: 'status', cell: (e) => <DomainStatus status={e.status} tones={EXPENSE_TONES} /> },
            ]}
            rows={query.data?.data}
            rowKey={(e) => e.id}
            loading={query.isLoading}
            fetching={query.isFetching}
            error={query.error}
            sort={String(list.params.sort ?? '')}
            onSortChange={list.setSort}
            meta={query.data?.meta}
            onPageChange={list.setPage}
            onRowClick={(e) => navigate(`/app/expenses/${e.id}`)}
            empty={<EmptyState icon={<Receipt className="h-5 w-5" />} title="No expenses" />}
          />
        </Card>
      )}
      {creating && <ExpenseForm onClose={() => setCreating(false)} onSaved={(e) => navigate(`/app/expenses/${e.id}`)} />}
    </>
  );
}
