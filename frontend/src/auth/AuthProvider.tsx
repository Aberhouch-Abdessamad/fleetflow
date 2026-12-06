import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { api, onUnauthorized, tokenStore } from '@/lib/api';
import type { ApiItem } from '@/types/api';
import type { AuthUser } from '@/types/models';

interface LoginResult {
  token: string;
  token_type: 'Bearer';
  user: AuthUser;
}

interface AuthContextValue {
  user: AuthUser | null;
  status: 'loading' | 'authenticated' | 'guest';
  login: (email: string, password: string) => Promise<AuthUser>;
  /** Store a token issued elsewhere (e.g. company registration). */
  acceptSession: (token: string, user: AuthUser) => void;
  logout: () => Promise<void>;
  refresh: () => Promise<AuthUser | null>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [status, setStatus] = useState<AuthContextValue['status']>(tokenStore.get() ? 'loading' : 'guest');

  const reset = useCallback(() => {
    tokenStore.clear();
    setUser(null);
    setStatus('guest');
    queryClient.clear();
  }, [queryClient]);

  const refresh = useCallback(async () => {
    if (!tokenStore.get()) {
      setStatus('guest');
      return null;
    }
    try {
      const res = await api.get<ApiItem<AuthUser>>('/auth/me');
      setUser(res.data);
      setStatus('authenticated');
      return res.data;
    } catch {
      reset();
      return null;
    }
  }, [reset]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  useEffect(() => onUnauthorized(reset), [reset]);

  const acceptSession = useCallback(
    (token: string, nextUser: AuthUser) => {
      queryClient.clear();
      tokenStore.set(token);
      setUser(nextUser);
      setStatus('authenticated');
    },
    [queryClient],
  );

  const login = useCallback(
    async (email: string, password: string) => {
      const res = await api.post<ApiItem<LoginResult>>('/auth/login', { email, password, device_name: 'web' });
      acceptSession(res.data.token, res.data.user);
      return res.data.user;
    },
    [acceptSession],
  );

  const logout = useCallback(async () => {
    try {
      await api.post('/auth/logout');
    } finally {
      reset();
    }
  }, [reset]);

  const value = useMemo(
    () => ({ user, status, login, acceptSession, logout, refresh }),
    [user, status, login, acceptSession, logout, refresh],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside <AuthProvider>');
  return ctx;
}

/** The signed-in user. Only use below a guard that guarantees authentication. */
export function useCurrentUser(): AuthUser {
  const { user } = useAuth();
  if (!user) throw new Error('useCurrentUser requires an authenticated user');
  return user;
}
