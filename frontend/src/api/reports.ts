import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem } from '@/types/api';
import type { Report, ReportType, VehicleActivityData } from '@/types/models';
import { cleanParams } from './keys';

export type ReportFilters = { from: string; to: string; branch_id?: string; vehicle_id?: string; driver_id?: string };

export function useReport(type: ReportType, filters: ReportFilters) {
  return useQuery({
    queryKey: ['reports', type, filters],
    queryFn: () => api.get<ApiItem<Report>>(`/reports/${type}`, { params: cleanParams(filters) }).then((r) => r.data),
    placeholderData: keepPreviousData,
  });
}

export function exportReport(type: ReportType, filters: ReportFilters, format: 'csv' | 'xlsx') {
  return api.download(`/reports/${type}/export`, { ...cleanParams(filters), format }, `fleetflow-${type}.${format}`);
}

export function useVehicleActivity(id: number) {
  return useQuery({ queryKey: ['vehicles', 'activity', id], queryFn: () => api.get<ApiItem<VehicleActivityData>>(`/vehicles/${id}/activity`).then((r) => r.data) });
}
