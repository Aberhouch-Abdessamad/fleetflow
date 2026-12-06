import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, Paginated } from '@/types/api';
import type { CustomerAddress, PortalAccount, PortalOrder, PortalOrderSummary, PortalStats, PortalUser } from '@/types/models';
import { cleanParams } from './keys';

// ------------------------------------------------------ Customer side (/portal)
export function usePortalAccount() {
  return useQuery({ queryKey: ['portal', 'account'], queryFn: () => api.get<ApiItem<PortalAccount>>('/portal/account').then((r) => r.data), staleTime: 300_000 });
}

export function usePortalStats() {
  return useQuery({ queryKey: ['portal', 'stats'], queryFn: () => api.get<ApiItem<PortalStats>>('/portal/orders/stats').then((r) => r.data) });
}

export function usePortalOrders(params: { scope?: string; search?: string; page?: number }) {
  return useQuery({
    queryKey: ['portal', 'orders', params],
    queryFn: () => api.get<Paginated<PortalOrderSummary>>('/portal/orders', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
  });
}

/** Refreshes every 30 s while the order is on the road. */
export function usePortalOrder(id: number) {
  return useQuery({
    queryKey: ['portal', 'order', id],
    queryFn: () => api.get<ApiItem<PortalOrder>>(`/portal/orders/${id}`).then((r) => r.data),
    refetchInterval: (q) => (q.state.data?.delivery?.is_running ? 30_000 : false),
  });
}

export function useCreatePortalOrder() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (input: Record<string, unknown>) => api.post<ApiItem<PortalOrder>>('/portal/orders', input).then((r) => r.data),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['portal'] }),
  });
}

export function useCancelPortalOrder(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (reason: string) => api.post<ApiItem<PortalOrder>>(`/portal/orders/${id}/cancel`, { reason }).then((r) => r.data),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['portal'] }),
  });
}

export function usePortalAddresses() {
  return useQuery({ queryKey: ['portal', 'addresses'], queryFn: () => api.get<ApiItem<CustomerAddress[]>>('/portal/addresses').then((r) => r.data) });
}

export function useSavePortalAddress() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: Record<string, unknown> }) =>
      (id ? api.put<ApiItem<CustomerAddress>>(`/portal/addresses/${id}`, input) : api.post<ApiItem<CustomerAddress>>('/portal/addresses', input)).then((r) => r.data),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['portal', 'addresses'] }),
  });
}

export function useDeletePortalAddress() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api.delete(`/portal/addresses/${id}`),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['portal', 'addresses'] }),
  });
}

// ------------------------------------------- Staff side (customer detail page)
export function useCustomerPortalUsers(customerId: number, enabled = true) {
  return useQuery({
    queryKey: ['customers', customerId, 'portal-users'],
    queryFn: () => api.get<ApiItem<PortalUser[]>>(`/customers/${customerId}/portal-users`).then((r) => r.data),
    enabled,
  });
}

export function useInvitePortalUser(customerId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (input: { name: string; email: string; phone?: string | null; job_title?: string | null }) =>
      api.post<ApiItem<PortalUser[]>>(`/customers/${customerId}/portal-users`, input).then((r) => r.data),
    onSuccess: (data) => qc.setQueryData(['customers', customerId, 'portal-users'], data),
  });
}

export function usePortalUserAction(customerId: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ userId, action }: { userId: number; action: 'activate' | 'deactivate' | 'resend_invite' }) =>
      api.put<ApiItem<PortalUser[]>>(`/customers/${customerId}/portal-users/${userId}`, { action }).then((r) => r.data),
    onSuccess: (data) => qc.setQueryData(['customers', customerId, 'portal-users'], data),
  });
}
