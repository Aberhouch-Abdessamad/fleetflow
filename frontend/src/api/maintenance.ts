import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { MaintenanceCalendarEvent, MaintenanceCosts, MaintenanceOverview, MaintenanceRecord, MaintenanceRequestItem, MaintenanceScheduleItem, Workshop } from '@/types/models';
import { cleanParams } from './keys';

function useInvalidate() {
  const qc = useQueryClient();
  return (...roots: string[]) => roots.forEach((r) => void qc.invalidateQueries({ queryKey: [r] }));
}

export function useMaintenanceOverview() {
  return useQuery({ queryKey: ['maintenance', 'overview'], queryFn: () => api.get<ApiItem<MaintenanceOverview>>('/maintenance/overview').then((r) => r.data) });
}

export function useMaintenanceCalendar(range: { from: string; to: string } | null) {
  return useQuery({ queryKey: ['maintenance', 'calendar', range], queryFn: () => api.get<ApiItem<MaintenanceCalendarEvent[]>>('/maintenance/calendar', { params: range ?? {} }).then((r) => r.data), enabled: range !== null, placeholderData: keepPreviousData });
}

export function useMaintenanceRequests(params: ListParams) {
  return useQuery({ queryKey: ['maintenance', 'requests', params], queryFn: () => api.get<Paginated<MaintenanceRequestItem>>('/maintenance/requests', { params: cleanParams(params) }), placeholderData: keepPreviousData });
}

export function useMaintenanceRequest(id: number) {
  return useQuery({ queryKey: ['maintenance', 'request', id], queryFn: () => api.get<ApiItem<MaintenanceRequestItem>>(`/maintenance/requests/${id}`).then((r) => r.data) });
}

export function useCreateMaintenanceRequest() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (input: Record<string, unknown>) => api.post<ApiItem<MaintenanceRequestItem>>('/maintenance/requests', input).then((r) => r.data), onSuccess: () => invalidate('maintenance', 'vehicles') });
}

export type MaintenanceAction =
  | { action: 'update'; input: Record<string, unknown> }
  | { action: 'approve'; input: Record<string, unknown> }
  | { action: 'reject'; reason: string }
  | { action: 'cancel'; reason: string }
  | { action: 'start' }
  | { action: 'complete'; form: FormData };

export function useMaintenanceAction(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: MaintenanceAction) => {
      const r = (p: Promise<{ data: MaintenanceRequestItem }>) => p.then((x) => x.data);
      const base = `/maintenance/requests/${id}`;
      switch (a.action) {
        case 'update': return r(api.put(base, a.input));
        case 'approve': return r(api.post(`${base}/approve`, a.input));
        case 'reject': return r(api.post(`${base}/reject`, { reason: a.reason }));
        case 'cancel': return r(api.post(`${base}/cancel`, { reason: a.reason }));
        case 'start': return r(api.post(`${base}/start`));
        case 'complete': return r(api.post(`${base}/complete`, a.form));
      }
    },
    onSuccess: () => invalidate('maintenance', 'vehicles', 'expenses', 'inspections', 'incidents'),
  });
}

export function useMaintenanceRecords(params: ListParams) {
  return useQuery({ queryKey: ['maintenance', 'records', params], queryFn: () => api.get<Paginated<MaintenanceRecord>>('/maintenance/records', { params: cleanParams(params) }), placeholderData: keepPreviousData });
}

export function useMaintenanceCosts(params: { from?: string; to?: string; vehicle_id?: string | number }) {
  return useQuery({ queryKey: ['maintenance', 'costs', params], queryFn: () => api.get<ApiItem<MaintenanceCosts>>('/maintenance/records/costs', { params: cleanParams(params) }).then((r) => r.data), placeholderData: keepPreviousData });
}

export function useMaintenanceSchedules(vehicleId?: number | string) {
  return useQuery({ queryKey: ['maintenance', 'schedules', vehicleId ?? null], queryFn: () => api.get<ApiItem<MaintenanceScheduleItem[]>>('/maintenance/schedules', { params: vehicleId ? { vehicle_id: vehicleId } : {} }).then((r) => r.data) });
}

export function useSaveSchedule() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: Record<string, unknown> }) =>
      (id ? api.put<ApiItem<MaintenanceScheduleItem>>(`/maintenance/schedules/${id}`, input) : api.post<ApiItem<MaintenanceScheduleItem>>('/maintenance/schedules', input)).then((r) => r.data),
    onSuccess: () => invalidate('maintenance', 'vehicles'),
  });
}

export function useDeleteSchedule() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/maintenance/schedules/${id}`), onSuccess: () => invalidate('maintenance') });
}

export function useWorkshops(all = false) {
  return useQuery({ queryKey: ['workshops', all], queryFn: () => api.get<ApiItem<Workshop[]>>('/workshops', { params: all ? { all: 1 } : {} }).then((r) => r.data) });
}

export function useSaveWorkshop() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: Partial<Workshop> }) =>
      (id ? api.put<ApiItem<Workshop>>(`/workshops/${id}`, input) : api.post<ApiItem<Workshop>>('/workshops', input)).then((r) => r.data),
    onSuccess: () => invalidate('workshops'),
  });
}
