import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { Expense, ExpenseCategory, ExpenseSummary, FuelAnalytics, FuelRecord, PaymentMethod } from '@/types/models';
import { cleanParams } from './keys';

function useInvalidate() {
  const qc = useQueryClient();
  return (...roots: string[]) => roots.forEach((r) => void qc.invalidateQueries({ queryKey: [r] }));
}

// ---------------------------------------------------------------------- Fuel
export function useFuelRecords(params: ListParams, enabled = true) {
  return useQuery({ queryKey: ['fuel', 'list', params], queryFn: () => api.get<Paginated<FuelRecord>>('/fuel-records', { params: cleanParams(params) }), placeholderData: keepPreviousData, enabled });
}

export function useFuelRecord(id: number) {
  return useQuery({ queryKey: ['fuel', 'detail', id], queryFn: () => api.get<ApiItem<FuelRecord>>(`/fuel-records/${id}`).then((r) => r.data) });
}

export function useFuelAnalytics(params: { from?: string; to?: string; vehicle_id?: number | string }) {
  return useQuery({ queryKey: ['fuel', 'analytics', params], queryFn: () => api.get<ApiItem<FuelAnalytics>>('/fuel-records/analytics', { params: cleanParams(params) }).then((r) => r.data), placeholderData: keepPreviousData });
}

/** Back office posts to /fuel-records; drivers post to /driver/fuel. */
export function useSubmitFuel(asDriver = false) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (form: FormData) => api.post<ApiItem<FuelRecord>>(asDriver ? '/driver/fuel' : '/fuel-records', form).then((r) => r.data),
    onSuccess: () => invalidate('fuel', 'vehicles', 'expenses'),
  });
}

export function useReviewFuel(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (input: { decision: 'approve' | 'reject'; notes?: string }) => api.post<ApiItem<FuelRecord>>(`/fuel-records/${id}/review`, input).then((r) => r.data),
    onSuccess: () => invalidate('fuel', 'expenses'),
  });
}

// ------------------------------------------------------------------ Expenses
export function useExpenseCategories(all = false) {
  return useQuery({ queryKey: ['expense-categories', all], queryFn: () => api.get<ApiItem<ExpenseCategory[]>>('/expense-categories', { params: all ? { all: 1 } : {} }).then((r) => r.data), staleTime: 60_000 });
}

export function useSaveExpenseCategory() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: { name?: string; is_active?: boolean } }) =>
      (id ? api.put<ApiItem<ExpenseCategory>>(`/expense-categories/${id}`, input) : api.post<ApiItem<ExpenseCategory>>('/expense-categories', input)).then((r) => r.data),
    onSuccess: () => invalidate('expense-categories'),
  });
}

export function useExpenses(params: ListParams, enabled = true) {
  return useQuery({ queryKey: ['expenses', 'list', params], queryFn: () => api.get<Paginated<Expense>>('/expenses', { params: cleanParams(params) }), placeholderData: keepPreviousData, enabled });
}

export function useExpense(id: number) {
  return useQuery({ queryKey: ['expenses', 'detail', id], queryFn: () => api.get<ApiItem<Expense>>(`/expenses/${id}`).then((r) => r.data) });
}

export function useExpenseSummary(params: { from?: string; to?: string }) {
  return useQuery({ queryKey: ['expenses', 'summary', params], queryFn: () => api.get<ApiItem<ExpenseSummary>>('/expenses/summary', { params: cleanParams(params) }).then((r) => r.data), placeholderData: keepPreviousData });
}

export function useSubmitExpense() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (form: FormData) => api.post<ApiItem<Expense>>('/expenses', form).then((r) => r.data), onSuccess: () => invalidate('expenses') });
}

export type ExpenseAction =
  | { action: 'update'; input: Record<string, unknown> }
  | { action: 'receipts'; form: FormData }
  | { action: 'approve'; notes?: string }
  | { action: 'reject'; reason: string }
  | { action: 'pay'; payment_reference?: string; payment_method?: PaymentMethod }
  | { action: 'void'; reason: string }
  | { action: 'correct'; input: Record<string, unknown>; reason: string };

export function useExpenseAction(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: ExpenseAction) => {
      const r = (p: Promise<{ data: Expense }>) => p.then((x) => x.data);
      switch (a.action) {
        case 'update': return r(api.put(`/expenses/${id}`, a.input));
        case 'receipts': return r(api.post(`/expenses/${id}/receipts`, a.form));
        case 'approve': return r(api.post(`/expenses/${id}/approve`, { notes: a.notes }));
        case 'reject': return r(api.post(`/expenses/${id}/reject`, { reason: a.reason }));
        case 'pay': return r(api.post(`/expenses/${id}/pay`, { payment_reference: a.payment_reference, payment_method: a.payment_method }));
        case 'void': return r(api.post(`/expenses/${id}/void`, { reason: a.reason }));
        case 'correct': return r(api.post(`/expenses/${id}/correct`, { ...a.input, reason: a.reason }));
      }
    },
    onSuccess: () => invalidate('expenses', 'fuel'),
  });
}
