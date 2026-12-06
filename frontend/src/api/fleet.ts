import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { Attachment, Driver, FleetDocument, FleetOptions, OdometerReading, Vehicle } from '@/types/models';
import { cleanParams } from './keys';

export type OwnerKind = 'vehicles' | 'drivers';

export function useFleetOptions() {
  return useQuery({
    queryKey: ['fleet', 'options'],
    queryFn: () => api.get<ApiItem<FleetOptions>>('/fleet/options').then((r) => r.data),
    staleTime: 5 * 60_000,
  });
}

// ------------------------------------------------------------------ Vehicles
export function useVehicles(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ['vehicles', 'list', params],
    queryFn: () => api.get<Paginated<Vehicle>>('/vehicles', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useVehicleSummary() {
  return useQuery({
    queryKey: ['vehicles', 'summary'],
    queryFn: () => api.get<ApiItem<Record<string, number>>>('/vehicles/summary').then((r) => r.data),
  });
}

export function useVehicle(id: number) {
  return useQuery({ queryKey: ['vehicles', 'detail', id], queryFn: () => api.get<ApiItem<Vehicle>>(`/vehicles/${id}`).then((r) => r.data) });
}

function useInvalidate() {
  const qc = useQueryClient();
  return (...roots: string[]) => roots.forEach((r) => void qc.invalidateQueries({ queryKey: [r] }));
}

export type VehicleInput = Partial<Omit<Vehicle, 'id' | 'category' | 'branch' | 'status' | 'photo' | 'blockers'>> & {
  vehicle_category_id?: number;
  branch_id?: number | null;
};

export function useSaveVehicle() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: VehicleInput }) =>
      (id ? api.put<ApiItem<Vehicle>>(`/vehicles/${id}`, input) : api.post<ApiItem<Vehicle>>('/vehicles', input)).then((r) => r.data),
    onSuccess: () => invalidate('vehicles'),
  });
}

export function useVehicleStatus(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (input: { status: string; reason?: string }) => api.post<ApiItem<Vehicle>>(`/vehicles/${id}/status`, input).then((r) => r.data),
    onSuccess: () => invalidate('vehicles'),
  });
}

export function useDeleteVehicle() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/vehicles/${id}`), onSuccess: () => invalidate('vehicles') });
}

export function useMileage(vehicleId: number, page: number) {
  return useQuery({
    queryKey: ['vehicles', 'mileage', vehicleId, page],
    queryFn: () => api.get<Paginated<OdometerReading>>(`/vehicles/${vehicleId}/mileage`, { params: { page } }),
    placeholderData: keepPreviousData,
  });
}

export function useRecordMileage(vehicleId: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (input: { reading: number; recorded_at?: string }) => api.post(`/vehicles/${vehicleId}/mileage`, input),
    onSuccess: () => invalidate('vehicles'),
  });
}

export function useVehiclePhotos(vehicleId: number) {
  return useQuery({
    queryKey: ['vehicles', 'photos', vehicleId],
    queryFn: () => api.get<ApiItem<Attachment[]>>(`/vehicles/${vehicleId}/photos`).then((r) => r.data),
  });
}

export function useUploadVehiclePhoto(vehicleId: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (file: File) => {
      const form = new FormData();
      form.append('photo', file);
      return api.post<ApiItem<Attachment>>(`/vehicles/${vehicleId}/photos`, form).then((r) => r.data);
    },
    onSuccess: () => invalidate('vehicles'),
  });
}

export function useDeleteAttachment(...roots: string[]) {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/attachments/${id}`), onSuccess: () => invalidate(...roots) });
}

// ------------------------------------------------------------------- Drivers
export function useDrivers(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ['drivers', 'list', params],
    queryFn: () => api.get<Paginated<Driver>>('/drivers', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useDriverSummary() {
  return useQuery({
    queryKey: ['drivers', 'summary'],
    queryFn: () => api.get<ApiItem<Record<string, number>>>('/drivers/summary').then((r) => r.data),
  });
}

export function useDriver(id: number) {
  return useQuery({ queryKey: ['drivers', 'detail', id], queryFn: () => api.get<ApiItem<Driver>>(`/drivers/${id}`).then((r) => r.data) });
}

export type DriverInput = Partial<Omit<Driver, 'id' | 'branch' | 'user' | 'status' | 'photo' | 'blockers' | 'effective_license_categories'>> & {
  branch_id?: number | null;
  account_mode?: 'none' | 'invite' | 'link';
  user_id?: number | null;
};

export function useSaveDriver() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: DriverInput }) =>
      (id ? api.put<ApiItem<Driver>>(`/drivers/${id}`, input) : api.post<ApiItem<Driver>>('/drivers', input)).then((r) => r.data),
    onSuccess: () => invalidate('drivers', 'users'),
  });
}

export function useDriverAction(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: { action: 'approve' } | { action: 'status'; status: string; reason?: string } | { action: 'account'; mode: 'invite' | 'link'; user_id?: number }) => {
      if (a.action === 'approve') return api.post<ApiItem<Driver>>(`/drivers/${id}/approve`).then((r) => r.data);
      if (a.action === 'status') return api.post<ApiItem<Driver>>(`/drivers/${id}/status`, { status: a.status, reason: a.reason }).then((r) => r.data);
      return api.post<ApiItem<Driver>>(`/drivers/${id}/account`, { mode: a.mode, user_id: a.user_id }).then((r) => r.data);
    },
    onSuccess: () => invalidate('drivers', 'users'),
  });
}

export function useDeleteDriver() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/drivers/${id}`), onSuccess: () => invalidate('drivers') });
}

export function useUploadDriverPhoto(driverId: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (file: File) => {
      const form = new FormData();
      form.append('photo', file);
      return api.post<ApiItem<Attachment>>(`/drivers/${driverId}/photo`, form).then((r) => r.data);
    },
    onSuccess: () => invalidate('drivers'),
  });
}

// ----------------------------------------------------------------- Documents
export function useOwnerDocuments(owner: OwnerKind, id: number) {
  return useQuery({
    queryKey: ['documents', owner, id],
    queryFn: () => api.get<ApiItem<FleetDocument[]>>(`/${owner}/${id}/documents`).then((r) => r.data),
  });
}

export function useUploadDocument(owner: OwnerKind, id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (form: FormData) => api.post<ApiItem<FleetDocument>>(`/${owner}/${id}/documents`, form).then((r) => r.data),
    onSuccess: () => invalidate('documents', owner),
  });
}

export function useReviewVersion(owner: OwnerKind) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ versionId, action, reason }: { versionId: number; action: 'verify' | 'reject'; reason?: string }) =>
      api.post<ApiItem<FleetDocument>>(`/document-versions/${versionId}/${action}`, reason ? { reason } : undefined).then((r) => r.data),
    onSuccess: () => invalidate('documents', owner),
  });
}

export function useDocuments(params: ListParams) {
  return useQuery({
    queryKey: ['documents', 'list', params],
    queryFn: () => api.get<Paginated<FleetDocument>>('/documents', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
  });
}
