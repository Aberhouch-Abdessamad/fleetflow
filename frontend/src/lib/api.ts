import axios, { AxiosError, type AxiosRequestConfig } from 'axios';
import type { ApiErrorShape } from '@/types/api';

const TOKEN_KEY = 'ff-token';

export const tokenStore = {
  get: (): string | null => {
    try {
      return localStorage.getItem(TOKEN_KEY);
    } catch {
      return null;
    }
  },
  set: (token: string) => {
    try {
      localStorage.setItem(TOKEN_KEY, token);
    } catch {
      /* storage unavailable: session stays in memory only */
    }
  },
  clear: () => {
    try {
      localStorage.removeItem(TOKEN_KEY);
    } catch {
      /* ignore */
    }
  },
};

export const http = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api/v1',
  headers: { Accept: 'application/json' },
  timeout: 30_000,
});

http.interceptors.request.use((config) => {
  const token = tokenStore.get();
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

/** Listeners notified when the API reports the session is no longer valid. */
const unauthorizedListeners = new Set<() => void>();
export function onUnauthorized(listener: () => void): () => void {
  unauthorizedListeners.add(listener);
  return () => unauthorizedListeners.delete(listener);
}

export class ApiError extends Error implements ApiErrorShape {
  status: number;
  code: string;
  errors: Record<string, string[]>;

  constructor(shape: ApiErrorShape) {
    super(shape.message);
    this.name = 'ApiError';
    this.status = shape.status;
    this.code = shape.code;
    this.errors = shape.errors;
  }

  firstError(field: string): string | undefined {
    return this.errors[field]?.[0];
  }
}

http.interceptors.response.use(
  (response) => response,
  (error: AxiosError<{ message?: string; code?: string; errors?: Record<string, string[]> }>) => {
    const status = error.response?.status ?? 0;
    const body = error.response?.data;

    if (status === 401 || body?.code === 'ACCOUNT_INACTIVE') {
      tokenStore.clear();
      unauthorizedListeners.forEach((l) => l());
    }

    return Promise.reject(
      new ApiError({
        status,
        message:
          body?.message ??
          (status === 0 ? 'Unable to reach the server. Check your connection and try again.' : 'Something went wrong.'),
        code: body?.code ?? (status === 0 ? 'NETWORK_ERROR' : `HTTP_${status}`),
        errors: body?.errors ?? {},
      }),
    );
  },
);

/** Typed helpers that unwrap axios responses. */
export const api = {
  get: <T>(url: string, config?: AxiosRequestConfig) => http.get<T>(url, config).then((r) => r.data),
  post: <T>(url: string, data?: unknown, config?: AxiosRequestConfig) => http.post<T>(url, data, config).then((r) => r.data),
  put: <T>(url: string, data?: unknown, config?: AxiosRequestConfig) => http.put<T>(url, data, config).then((r) => r.data),
  delete: <T = void>(url: string, config?: AxiosRequestConfig) => http.delete<T>(url, config).then((r) => r.data),
  /** Download a protected file (exports) and hand it to the browser. */
  download: async (url: string, params: Record<string, unknown>, fallbackName: string): Promise<void> => {
    const res = await http.get<Blob>(url, { params, responseType: 'blob', validateStatus: () => true });
    if (res.status >= 400) {
      let body: { message?: string; code?: string; errors?: Record<string, string[]> } = {};
      try {
        body = JSON.parse(await res.data.text()) as typeof body;
      } catch {
        /* not JSON */
      }
      throw new ApiError({ status: res.status, message: body.message ?? 'Download failed.', code: body.code ?? `HTTP_${res.status}`, errors: body.errors ?? {} });
    }
    const disposition = String(res.headers['content-disposition'] ?? '');
    const name = /filename="?([^";]+)"?/i.exec(disposition)?.[1] ?? fallbackName;
    const href = URL.createObjectURL(res.data);
    const a = document.createElement('a');
    a.href = href;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(href), 10_000);
  },
  /** Fetch a protected binary (e.g. a logo) as an object URL. */
  blobUrl: async (url: string): Promise<string> => {
    const res = await http.get<Blob>(url, { responseType: 'blob' });
    return URL.createObjectURL(res.data);
  },
};

export function isApiError(e: unknown): e is ApiError {
  return e instanceof ApiError;
}
