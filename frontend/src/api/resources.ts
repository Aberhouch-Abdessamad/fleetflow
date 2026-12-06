import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ListParams, Paginated } from '@/types/api';
import type { Branch, Department, VehicleCategory } from '@/types/models';
import { cleanParams } from './keys';

/**
 * Generic CRUD hooks for simple tenant resources (branches, departments,
 * vehicle categories). Each resource gets typed wrappers below.
 */
function createResource<T extends { id: number }, Input>(endpoint: string, rootKey: string) {
  const useList = (params: ListParams, enabled = true) =>
    useQuery({
      queryKey: [rootKey, params],
      queryFn: () => api.get<Paginated<T>>(endpoint, { params: cleanParams(params) }),
      placeholderData: keepPreviousData,
      enabled,
    });

  const useSave = () => {
    const qc = useQueryClient();
    return useMutation({
      mutationFn: ({ id, input }: { id?: number; input: Input }) =>
        (id ? api.put<ApiItem<T>>(`${endpoint}/${id}`, input) : api.post<ApiItem<T>>(endpoint, input)).then((r) => r.data),
      onSuccess: () => {
        void qc.invalidateQueries({ queryKey: [rootKey] });
        void qc.invalidateQueries({ queryKey: ['company', 'overview'] });
      },
    });
  };

  const useRemove = () => {
    const qc = useQueryClient();
    return useMutation({
      mutationFn: (id: number) => api.delete(`${endpoint}/${id}`),
      onSuccess: () => {
        void qc.invalidateQueries({ queryKey: [rootKey] });
        void qc.invalidateQueries({ queryKey: ['company', 'overview'] });
      },
    });
  };

  return { useList, useSave, useRemove };
}

export interface BranchInput {
  name: string;
  code: string;
  email?: string | null;
  phone?: string | null;
  address?: string | null;
  city?: string | null;
  country?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  manager_user_id?: number | null;
  is_headquarters?: boolean;
  is_active?: boolean;
}

export interface DepartmentInput {
  name: string;
  code: string;
  branch_id?: number | null;
  description?: string | null;
  is_active?: boolean;
}

export interface VehicleCategoryInput {
  name: string;
  type: string;
  license_category?: string | null;
  description?: string | null;
  is_active?: boolean;
}

export const branches = createResource<Branch, BranchInput>('/branches', 'branches');
export const departments = createResource<Department, DepartmentInput>('/departments', 'departments');
export const vehicleCategories = createResource<VehicleCategory, VehicleCategoryInput>('/vehicle-categories', 'vehicle-categories');

export function useVehicleCategoryOptions() {
  return useQuery({
    queryKey: ['vehicle-categories', 'options'],
    queryFn: () =>
      api.get<ApiItem<{ types: string[]; license_categories: string[] }>>('/vehicle-categories/options').then((r) => r.data),
    staleTime: Infinity,
  });
}
