import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { Delivery, Geofence, Incident, Inspection, InspectionTemplate, InspectionType, LiveVehicle, TrackingAlert, Trip, TripTrail } from '@/types/models';
import { cleanParams } from './keys';

function useInvalidate() {
  const qc = useQueryClient();
  return (...roots: string[]) => roots.forEach((r) => void qc.invalidateQueries({ queryKey: [r] }));
}

// --------------------------------------------------------------- Inspections
export function useInspections(params: ListParams) {
  return useQuery({ queryKey: ['inspections', 'list', params], queryFn: () => api.get<Paginated<Inspection>>('/inspections', { params: cleanParams(params) }), placeholderData: keepPreviousData });
}

export function useInspection(id: number) {
  return useQuery({ queryKey: ['inspections', 'detail', id], queryFn: () => api.get<ApiItem<Inspection>>(`/inspections/${id}`).then((r) => r.data) });
}

export function useChecklist(args: { tripId?: number; vehicleId?: number; type: InspectionType } | null) {
  return useQuery({
    queryKey: ['inspections', 'checklist', args],
    queryFn: () => (args?.tripId
      ? api.get<ApiItem<InspectionTemplate | null>>(`/driver/trips/${args.tripId}/checklist`, { params: { type: args.type } })
      : api.get<ApiItem<InspectionTemplate | null>>('/inspections/checklist', { params: { vehicle_id: args?.vehicleId, type: args?.type } })).then((r) => r.data),
    enabled: args !== null,
  });
}

export function useSubmitInspection(tripId?: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (form: FormData) => api.post<ApiItem<Inspection>>(tripId ? `/driver/trips/${tripId}/inspections` : '/inspections', form).then((r) => r.data),
    onSuccess: () => invalidate('inspections', 'trips', 'vehicles', 'maintenance'),
  });
}

export function useReviewInspection(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: { action: 'review'; notes?: string } | { action: 'resolve'; issueId: number; reason: string }) =>
      (a.action === 'review' ? api.post<ApiItem<Inspection>>(`/inspections/${id}/review`, { notes: a.notes }) : api.post<ApiItem<Inspection>>(`/inspection-issues/${a.issueId}/resolve`, { reason: a.reason })).then((r) => r.data),
    onSuccess: () => invalidate('inspections', 'vehicles'),
  });
}

export function useInspectionTemplates() {
  return useQuery({ queryKey: ['inspection-templates'], queryFn: () => api.get<ApiItem<InspectionTemplate[]>>('/inspection-templates').then((r) => r.data) });
}

export function useSaveTemplate() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: { name: string; type: InspectionType; vehicle_category_id: number | null; is_active: boolean; items: { label: string; description?: string | null; is_critical: boolean; requires_photo_on_fail: boolean }[] } }) =>
      (id ? api.put<ApiItem<InspectionTemplate>>(`/inspection-templates/${id}`, input) : api.post<ApiItem<InspectionTemplate>>('/inspection-templates', input)).then((r) => r.data),
    onSuccess: () => invalidate('inspection-templates', 'inspections'),
  });
}

// ----------------------------------------------------------------- Incidents
export function useIncidents(params: ListParams) {
  return useQuery({ queryKey: ['incidents', 'list', params], queryFn: () => api.get<Paginated<Incident>>('/incidents', { params: cleanParams(params) }), placeholderData: keepPreviousData });
}

export function useIncident(id: number) {
  return useQuery({ queryKey: ['incidents', 'detail', id], queryFn: () => api.get<ApiItem<Incident>>(`/incidents/${id}`).then((r) => r.data) });
}

export function useReportIncident() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (form: FormData) => api.post<ApiItem<Incident>>('/incidents', form).then((r) => r.data), onSuccess: () => invalidate('incidents', 'trips', 'maintenance') });
}

export function useIncidentAction(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: { action: 'acknowledge' } | { action: 'resolve'; reason: string }) =>
      api.post<ApiItem<Incident>>(`/incidents/${id}/${a.action}`, a.action === 'resolve' ? { reason: a.reason } : undefined).then((r) => r.data),
    onSuccess: () => invalidate('incidents', 'vehicles'),
  });
}

// ------------------------------------------------------------------ Tracking
export function useLiveVehicles(pollMs: number | false) {
  return useQuery({ queryKey: ['tracking', 'live'], queryFn: () => api.get<ApiItem<LiveVehicle[]>>('/tracking/live').then((r) => r.data), refetchInterval: pollMs });
}

export function useTripTrail(tripId: number | null, pollMs: number | false = false) {
  return useQuery({
    queryKey: ['tracking', 'trail', tripId],
    queryFn: () => api.get<ApiItem<TripTrail>>(`/tracking/trips/${tripId}`).then((r) => r.data),
    enabled: tripId !== null,
    refetchInterval: pollMs,
  });
}

export function useTrackingAlerts(params: { open?: boolean; trip_id?: number }, pollMs: number | false = 30_000) {
  return useQuery({
    queryKey: ['tracking', 'alerts', params],
    queryFn: () => api.get<Paginated<TrackingAlert>>('/tracking/alerts', { params: { ...(params.open ? { open: 1 } : {}), ...(params.trip_id ? { trip_id: params.trip_id } : {}) } }),
    refetchInterval: pollMs,
  });
}

export function useAcknowledgeAlert() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.post(`/tracking/alerts/${id}/acknowledge`), onSuccess: () => invalidate('tracking') });
}

export function useDemoStep(tripId: number) {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: () => api.post(`/tracking/trips/${tripId}/demo-step`), onSuccess: () => invalidate('tracking') });
}

export function useGeofences() {
  return useQuery({ queryKey: ['tracking', 'geofences'], queryFn: () => api.get<ApiItem<Geofence[]>>('/geofences').then((r) => r.data) });
}

export function useSaveGeofence() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: Omit<Geofence, 'id'> }) => (id ? api.put(`/geofences/${id}`, input) : api.post('/geofences', input)),
    onSuccess: () => invalidate('tracking'),
  });
}

export function useDeleteGeofence() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/geofences/${id}`), onSuccess: () => invalidate('tracking') });
}

// ---------------------------------------------------------- Driver execution
type DriverAction =
  | { action: 'start'; departure_mileage: number }
  | { action: 'arrive'; stopId: number }
  | { action: 'delay'; reason: string; expected_arrival_at?: string | null }
  | { action: 'resume' }
  | { action: 'finish'; arrival_mileage: number; notes?: string | null };

export function useDriverTripAction(tripId: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: DriverAction) => {
      const base = `/driver/trips/${tripId}`;
      const r = (p: Promise<ApiItem<Trip>>) => p.then((x) => x.data);
      switch (a.action) {
        case 'start': return r(api.post(`${base}/start`, { departure_mileage: a.departure_mileage }));
        case 'arrive': return r(api.post(`${base}/stops/${a.stopId}/arrive`));
        case 'delay': return r(api.post(`${base}/delay`, { reason: a.reason, expected_arrival_at: a.expected_arrival_at }));
        case 'resume': return r(api.post(`${base}/resume`));
        case 'finish': return r(api.post(`${base}/finish`, { arrival_mileage: a.arrival_mileage, notes: a.notes }));
      }
    },
    onSuccess: () => invalidate('trips', 'orders'),
  });
}

export function useRecordDelivery(tripId: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ stopId, form }: { stopId: number; form: FormData }) => api.post<ApiItem<Delivery>>(`/driver/trips/${tripId}/stops/${stopId}/delivery`, form).then((r) => r.data),
    onSuccess: () => invalidate('trips', 'orders'),
  });
}

export function useMyInspections() {
  return useQuery({ queryKey: ['inspections', 'mine'], queryFn: () => api.get<Paginated<Inspection>>('/driver/inspections') });
}

export function useMyIncidents() {
  return useQuery({ queryKey: ['incidents', 'mine'], queryFn: () => api.get<Paginated<Incident>>('/driver/incidents') });
}

export function postLocations(tripId: number, points: { latitude: number; longitude: number; recorded_at: string; speed_kmh?: number | null; heading?: number | null; accuracy_m?: number | null }[]) {
  return api.post<ApiItem<{ accepted: number; rejected: number }>>(`/driver/trips/${tripId}/locations`, { points });
}
