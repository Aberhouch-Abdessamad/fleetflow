import { can } from '@/lib/permissions';
import { useAuth } from './AuthProvider';

export function usePermission(permission: string | string[]): boolean {
  const { user } = useAuth();
  return can(user, permission);
}
