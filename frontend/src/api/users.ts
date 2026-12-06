import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ApiMessage, ListParams, Paginated } from '@/types/api';
import type { PermissionGroup, RoleDefinition, RoleName, User } from '@/types/models';
import { cleanParams, keys } from './keys';

export interface UserInput {
  name: string;
  email: string;
  phone?: string | null;
  job_title?: string | null;
  branch_id?: number | null;
  department_id?: number | null;
  roles?: RoleName[];
}

export function useUsers(params: ListParams, enabled = true) {
  return useQuery({
    queryKey: keys.users.list(params),
    queryFn: () => api.get<Paginated<User>>('/users', { params: cleanParams(params) }),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useUser(id: number) {
  return useQuery({
    queryKey: keys.users.detail(id),
    queryFn: () => api.get<ApiItem<User>>(`/users/${id}`).then((r) => r.data),
  });
}

function useUserMutation<V>(fn: (v: V) => Promise<User>) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: (user) => {
      qc.setQueryData(keys.users.detail(user.id), user);
      void qc.invalidateQueries({ queryKey: keys.users.all });
      void qc.invalidateQueries({ queryKey: keys.company.overview });
    },
  });
}

export function useSaveUser() {
  return useUserMutation(({ id, input }: { id?: number; input: UserInput }) =>
    (id ? api.put<ApiItem<User>>(`/users/${id}`, input) : api.post<ApiItem<User>>('/users', input)).then((r) => r.data),
  );
}

export function useSetUserActive() {
  return useUserMutation(({ id, active }: { id: number; active: boolean }) =>
    api.post<ApiItem<User>>(`/users/${id}/${active ? 'activate' : 'deactivate'}`).then((r) => r.data),
  );
}

export function useSyncRoles() {
  return useUserMutation(({ id, roles }: { id: number; roles: RoleName[] }) =>
    api.put<ApiItem<User>>(`/users/${id}/roles`, { roles }).then((r) => r.data),
  );
}

export function useSyncPermissions() {
  return useUserMutation(({ id, permissions }: { id: number; permissions: string[] }) =>
    api.put<ApiItem<User>>(`/users/${id}/permissions`, { permissions }).then((r) => r.data),
  );
}

export function useSendPasswordReset() {
  return useMutation({
    mutationFn: (id: number) => api.post<ApiMessage>(`/users/${id}/send-password-reset`),
  });
}

export function useRoles() {
  return useQuery({
    queryKey: keys.roles,
    queryFn: () => api.get<ApiItem<RoleDefinition[]>>('/roles').then((r) => r.data),
    staleTime: Infinity,
  });
}

export function usePermissionGroups() {
  return useQuery({
    queryKey: keys.permissions,
    queryFn: () => api.get<ApiItem<PermissionGroup[]>>('/permissions').then((r) => r.data),
    staleTime: Infinity,
  });
}
