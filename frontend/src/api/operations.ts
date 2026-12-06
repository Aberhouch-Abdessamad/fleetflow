import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { Availability, Customer, CustomerAddress, DispatchBoard, Order, PublicTracking, Trip } from '@/types/models';
import { cleanParams } from './keys';

function useInvalidate() {
  const qc = useQueryClient();
  return (...roots: string[]) => roots.forEach((r) => void qc.invalidateQueries({ queryKey: [r] }));
}

// ----------------------------------------------------------------- Customers
export function useCustomers(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ['customers', 'list', params],
    queryFn: () => api.get<Paginated<Customer>>('/customers', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useCustomer(id: number | null) {
  return useQuery({
    queryKey: ['customers', 'detail', id],
    queryFn: () => api.get<ApiItem<Customer>>(`/customers/${id}`).then((r) => r.data),
    enabled: id !== null && id > 0,
  });
}

export type CustomerInput = Partial<Pick<Customer, 'name' | 'company_name' | 'email' | 'phone' | 'billing_address' | 'notes' | 'is_active'>>;

export function useSaveCustomer() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: CustomerInput }) =>
      (id ? api.put<ApiItem<Customer>>(`/customers/${id}`, input) : api.post<ApiItem<Customer>>('/customers', input)).then((r) => r.data),
    onSuccess: () => invalidate('customers'),
  });
}

export function useDeleteCustomer() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/customers/${id}`), onSuccess: () => invalidate('customers') });
}

export type AddressInput = Partial<Omit<CustomerAddress, 'id' | 'full_address'>>;

export function useSaveAddress(customerId: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: AddressInput }) =>
      (id ? api.put<ApiItem<CustomerAddress>>(`/customer-addresses/${id}`, input) : api.post<ApiItem<CustomerAddress>>(`/customers/${customerId}/addresses`, input)).then((r) => r.data),
    onSuccess: () => invalidate('customers'),
  });
}

export function useDeleteAddress() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api.delete(`/customer-addresses/${id}`), onSuccess: () => invalidate('customers') });
}

// -------------------------------------------------------------------- Orders
export function useOrders(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ['orders', 'list', params],
    queryFn: () => api.get<Paginated<Order>>('/orders', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useOrderSummary() {
  return useQuery({ queryKey: ['orders', 'summary'], queryFn: () => api.get<ApiItem<Record<string, number>>>('/orders/summary').then((r) => r.data) });
}

export function useOrder(id: number) {
  return useQuery({ queryKey: ['orders', 'detail', id], queryFn: () => api.get<ApiItem<Order>>(`/orders/${id}`).then((r) => r.data) });
}

export interface OrderInput {
  customer_id?: number;
  delivery_address_id?: number | null;
  pickup_address?: string;
  pickup_latitude?: number | null;
  pickup_longitude?: number | null;
  delivery_address?: string;
  delivery_latitude?: number | null;
  delivery_longitude?: number | null;
  delivery_contact_name?: string | null;
  delivery_contact_phone?: string | null;
  package_description?: string | null;
  cargo_weight_kg?: number;
  quantity?: number;
  requested_delivery_date?: string | null;
  priority?: string;
  special_instructions?: string | null;
  items?: { description: string; sku?: string | null; quantity: number; unit_weight_kg?: number }[];
}

export function useSaveOrder() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: OrderInput }) =>
      (id ? api.put<ApiItem<Order>>(`/orders/${id}`, input) : api.post<ApiItem<Order>>('/orders', input)).then((r) => r.data),
    onSuccess: () => invalidate('orders', 'dispatch'),
  });
}

export function useOrderAction(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: { action: 'confirm' } | { action: 'cancel'; reason: string } | { action: 'resolve-failure'; resolution: 'reschedule' | 'return'; note?: string }) => {
      if (a.action === 'confirm') return api.post<ApiItem<Order>>(`/orders/${id}/confirm`).then((r) => r.data);
      if (a.action === 'cancel') return api.post<ApiItem<Order>>(`/orders/${id}/cancel`, { reason: a.reason }).then((r) => r.data);
      return api.post<ApiItem<Order>>(`/orders/${id}/resolve-failure`, { action: a.resolution, note: a.note }).then((r) => r.data);
    },
    onSuccess: () => invalidate('orders', 'dispatch', 'trips'),
  });
}

// --------------------------------------------------------------------- Trips
export function useTrips(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: ['trips', 'list', params],
    queryFn: () => api.get<Paginated<Trip>>('/trips', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useTripCalendar(range: { start: string; end: string } | null) {
  return useQuery({
    queryKey: ['trips', 'calendar', range],
    queryFn: () => api.get<ApiItem<Trip[]>>('/trips/calendar', { params: range ?? {} }).then((r) => r.data),
    enabled: range !== null,
    placeholderData: keepPreviousData,
  });
}

export function useTrip(id: number, opts: { driver?: boolean; refetchInterval?: number } = {}) {
  return useQuery({
    queryKey: ['trips', 'detail', id, opts.driver ? 'driver' : 'staff'],
    queryFn: () => api.get<ApiItem<Trip>>(opts.driver ? `/driver/trips/${id}` : `/trips/${id}`).then((r) => r.data),
    ...(opts.refetchInterval ? { refetchInterval: opts.refetchInterval } : {}),
  });
}

export interface TripInput {
  trip_type?: string;
  branch_id?: number | null;
  origin_address?: string;
  origin_latitude?: number | null;
  origin_longitude?: number | null;
  destination_address?: string;
  destination_latitude?: number | null;
  destination_longitude?: number | null;
  planned_departure_at?: string | null;
  expected_arrival_at?: string | null;
  cargo_weight_kg?: number;
  planned_distance_km?: number | null;
  priority?: string;
  notes?: string | null;
  order_ids?: number[];
  schedule?: boolean;
}

export function useSaveTrip() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id?: number; input: TripInput }) =>
      (id ? api.put<ApiItem<Trip>>(`/trips/${id}`, input) : api.post<ApiItem<Trip>>('/trips', input)).then((r) => r.data),
    onSuccess: () => invalidate('trips', 'orders', 'dispatch'),
  });
}

type TripAction =
  | { action: 'schedule' }
  | { action: 'cancel'; reason: string }
  | { action: 'assign'; driver_id: number; vehicle_id: number }
  | { action: 'unassign'; reason?: string }
  | { action: 'link'; order_ids: number[] }
  | { action: 'unlink'; order_id: number }
  | { action: 'reorder'; stop_ids: number[] }
  | { action: 'fail'; reason: string };

export function useTripAction(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: TripAction) => {
      const r = (p: Promise<ApiItem<Trip>>) => p.then((x) => x.data);
      switch (a.action) {
        case 'schedule': return r(api.post(`/trips/${id}/schedule`));
        case 'cancel': return r(api.post(`/trips/${id}/cancel`, { reason: a.reason }));
        case 'assign': return r(api.post(`/trips/${id}/assign`, { driver_id: a.driver_id, vehicle_id: a.vehicle_id }));
        case 'unassign': return r(api.post(`/trips/${id}/unassign`, { reason: a.reason }));
        case 'link': return r(api.post(`/trips/${id}/orders`, { order_ids: a.order_ids }));
        case 'unlink': return r(api.delete(`/trips/${id}/orders/${a.order_id}`));
        case 'reorder': return r(api.put(`/trips/${id}/stops/order`, { stop_ids: a.stop_ids }));
        case 'fail': return r(api.post(`/trips/${id}/fail`, { reason: a.reason }));
      }
    },
    onSuccess: () => invalidate('trips', 'orders', 'dispatch', 'vehicles', 'drivers', 'tracking'),
  });
}

export function useAvailability(tripId: number, vehicleId: number | null, enabled: boolean) {
  return useQuery({
    queryKey: ['trips', 'availability', tripId, vehicleId],
    queryFn: () => api.get<ApiItem<Availability>>(`/trips/${tripId}/availability`, { params: vehicleId ? { vehicle_id: vehicleId } : {} }).then((r) => r.data),
    enabled,
    placeholderData: keepPreviousData,
  });
}

export function useDispatchBoard() {
  return useQuery({
    queryKey: ['dispatch', 'board'],
    queryFn: () => api.get<ApiItem<DispatchBoard>>('/dispatch/board').then((r) => r.data),
    refetchInterval: 60_000,
  });
}

// ------------------------------------------------------------- Driver portal
export function useMyTrips(scope: 'active' | 'upcoming' | 'today' | 'history') {
  return useQuery({
    queryKey: ['trips', 'mine', scope],
    queryFn: () => api.get<Paginated<Trip>>('/driver/trips', { params: { scope } }),
  });
}

export function useRespondToTrip(id: number) {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (a: { accept: true; note?: string } | { accept: false; reason: string }) =>
      (a.accept ? api.post<ApiItem<Trip>>(`/driver/trips/${id}/accept`, { note: a.note }) : api.post<ApiItem<Trip>>(`/driver/trips/${id}/reject`, { reason: a.reason })).then((r) => r.data),
    onSuccess: () => invalidate('trips'),
  });
}

// ------------------------------------------------------------ Public tracking
export function usePublicTracking(token: string) {
  return useQuery({
    queryKey: ['public-tracking', token],
    queryFn: () => api.get<ApiItem<PublicTracking>>(`/public/track/${token}`).then((r) => r.data),
    retry: false,
    refetchInterval: 120_000,
  });
}
