import type { ListParams } from '@/types/api';

/** Central query-key factory, so invalidation stays consistent. */
export const keys = {
  me: ['me'] as const,
  platform: {
    stats: ['platform', 'stats'] as const,
    companies: (p: ListParams) => ['platform', 'companies', p] as const,
    companiesAll: ['platform', 'companies'] as const,
    company: (id: number) => ['platform', 'company', id] as const,
    auditLogs: (p: ListParams) => ['platform', 'audit-logs', p] as const,
  },
  company: {
    profile: ['company', 'profile'] as const,
    settings: ['company', 'settings'] as const,
    settingsOptions: ['company', 'settings', 'options'] as const,
    overview: ['company', 'overview'] as const,
  },
  branches: { all: ['branches'] as const, list: (p: ListParams) => ['branches', p] as const },
  departments: { all: ['departments'] as const, list: (p: ListParams) => ['departments', p] as const },
  vehicleCategories: {
    all: ['vehicle-categories'] as const,
    list: (p: ListParams) => ['vehicle-categories', p] as const,
    options: ['vehicle-categories', 'options'] as const,
  },
  users: {
    all: ['users'] as const,
    list: (p: ListParams) => ['users', 'list', p] as const,
    detail: (id: number) => ['users', 'detail', id] as const,
  },
  roles: ['roles'] as const,
  permissions: ['permissions'] as const,
  auditLogs: (p: ListParams) => ['audit-logs', p] as const,
};

/** Strip empty filters so they are not sent as `?status=`. */
export function cleanParams(p: ListParams): ListParams {
  return Object.fromEntries(Object.entries(p).filter(([, v]) => v !== undefined && v !== '' && v !== null)) as ListParams;
}
