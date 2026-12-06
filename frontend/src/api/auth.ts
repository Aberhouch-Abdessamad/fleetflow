import { useMutation } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { ApiItem, ApiMessage } from '@/types/api';
import type { AuthUser } from '@/types/models';

export function useForgotPassword() {
  return useMutation({ mutationFn: (email: string) => api.post<ApiMessage>('/auth/forgot-password', { email }) });
}

export function useResetPassword() {
  return useMutation({
    mutationFn: (input: { token: string; email: string; password: string; password_confirmation: string }) =>
      api.post<ApiMessage>('/auth/reset-password', input),
  });
}

export function useRegisterCompany() {
  return useMutation({
    mutationFn: (form: FormData) =>
      api.post<ApiItem<{ token: string; token_type: 'Bearer'; user: AuthUser }> & ApiMessage>('/auth/register-company', form),
  });
}

export function useUpdateProfile() {
  return useMutation({
    mutationFn: (input: { name: string; phone: string | null; job_title: string | null }) =>
      api.put<ApiItem<AuthUser>>('/auth/profile', input).then((r) => r.data),
  });
}

export function useUpdatePassword() {
  return useMutation({
    mutationFn: (input: { current_password: string; password: string; password_confirmation: string }) =>
      api.put<ApiMessage>('/auth/password', input),
  });
}
