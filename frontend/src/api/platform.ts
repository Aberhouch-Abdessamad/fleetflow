import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { AuditLog, Company, PlatformStats } from '@/types/models';
import { cleanParams, keys } from './keys';

export function usePlatformStats() {
  return useQuery({
    queryKey: keys.platform.stats,
    queryFn: () => api.get<ApiItem<PlatformStats>>('/platform/stats').then((r) => r.data),
  });
}

export function usePlatformCompanies(params: ListParams) {
  return useQuery({
    queryKey: keys.platform.companies(params),
    queryFn: () => api.get<Paginated<Company>>('/platform/companies', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
  });
}

export function usePlatformCompany(id: number) {
  return useQuery({
    queryKey: keys.platform.company(id),
    queryFn: () => api.get<ApiItem<Company>>(`/platform/companies/${id}`).then((r) => r.data),
  });
}

type ReviewAction = 'approve' | 'reject' | 'suspend' | 'activate';

export function useCompanyReview(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ action, reason }: { action: ReviewAction; reason?: string }) =>
      api.post<ApiItem<Company>>(`/platform/companies/${id}/${action}`, reason ? { reason } : undefined).then((r) => r.data),
    onSuccess: (company) => {
      qc.setQueryData(keys.platform.company(id), company);
      void qc.invalidateQueries({ queryKey: keys.platform.companiesAll });
      void qc.invalidateQueries({ queryKey: keys.platform.stats });
    },
  });
}

export function usePlatformAuditLogs(params: ListParams) {
  return useQuery({
    queryKey: keys.platform.auditLogs(params),
    queryFn: () => api.get<Paginated<AuditLog>>('/platform/audit-logs', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
  });
}
