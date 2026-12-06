import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { AuditLog, Company, CompanyOverview, CompanySettings, SettingsOptions } from '@/types/models';
import { cleanParams, keys } from './keys';

export function useCompanyOverview() {
  return useQuery({
    queryKey: keys.company.overview,
    queryFn: () => api.get<ApiItem<CompanyOverview>>('/dashboard/overview').then((r) => r.data),
  });
}

export function useCompanyProfile() {
  return useQuery({
    queryKey: keys.company.profile,
    queryFn: () => api.get<ApiItem<Company>>('/company').then((r) => r.data),
  });
}

export type CompanyProfileInput = Pick<
  Company,
  'name' | 'phone' | 'country' | 'city' | 'address' | 'contact_person_name' | 'contact_person_phone'
>;

export function useUpdateCompanyProfile() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (input: CompanyProfileInput) => api.put<ApiItem<Company>>('/company', input).then((r) => r.data),
    onSuccess: (company) => {
      qc.setQueryData(keys.company.profile, company);
      void qc.invalidateQueries({ queryKey: keys.company.overview });
    },
  });
}

export function useUploadLogo() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (file: File) => {
      const form = new FormData();
      form.append('logo', file);
      return api.post<ApiItem<Company>>('/company/logo', form).then((r) => r.data);
    },
    onSuccess: (company) => {
      qc.setQueryData(keys.company.profile, company);
      void qc.invalidateQueries({ queryKey: ['logo'] });
      void qc.invalidateQueries({ queryKey: keys.company.overview });
    },
  });
}

export function useCompanySettings() {
  return useQuery({
    queryKey: keys.company.settings,
    queryFn: () => api.get<ApiItem<CompanySettings>>('/company/settings').then((r) => r.data),
  });
}

export function useSettingsOptions() {
  return useQuery({
    queryKey: keys.company.settingsOptions,
    queryFn: () => api.get<ApiItem<SettingsOptions>>('/company/settings/options').then((r) => r.data),
    staleTime: Infinity,
  });
}

export function useUpdateCompanySettings() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (input: Partial<CompanySettings>) =>
      api.put<ApiItem<CompanySettings>>('/company/settings', input).then((r) => r.data),
    onSuccess: (settings) => {
      qc.setQueryData(keys.company.settings, settings);
      void qc.invalidateQueries({ queryKey: keys.company.overview });
    },
  });
}

export function useAuditLogs(params: ListParams) {
  return useQuery({
    queryKey: keys.auditLogs(params),
    queryFn: () => api.get<Paginated<AuditLog>>('/audit-logs', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
  });
}

/** Protected logo as an object URL (bearer auth cannot be sent from <img>). */
export function useLogoUrl(path: string | null) {
  return useQuery({
    queryKey: ['logo', path],
    queryFn: () => api.blobUrl(path as string),
    enabled: path !== null,
    staleTime: 5 * 60_000,
    gcTime: 10 * 60_000,
    retry: false,
  });
}
