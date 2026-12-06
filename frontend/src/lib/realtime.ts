import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect, useRef } from 'react';
import { tokenStore } from './api';

/**
 * Laravel Reverb connection. When VITE_REVERB_APP_KEY is not set the app
 * works without push and falls back to polling (callers pass a poll interval).
 */
let echo: Echo<'reverb'> | null | undefined;

export function getEcho(): Echo<'reverb'> | null {
  if (echo !== undefined) return echo;
  const key = import.meta.env.VITE_REVERB_APP_KEY;
  if (!key) return (echo = null);

  (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
  const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'http';
  const apiUrl = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api/v1';

  echo = new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: import.meta.env.VITE_REVERB_HOST ?? 'localhost',
    wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 8080),
    wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: `${apiUrl}/broadcasting/auth`,
    auth: { headers: { Authorization: `Bearer ${tokenStore.get() ?? ''}`, Accept: 'application/json' } },
  });
  return echo;
}

export const realtimeEnabled = (): boolean => Boolean(import.meta.env.VITE_REVERB_APP_KEY);

/** Subscribe to the company tracking channel for the lifetime of a component. */
export function useTrackingChannel(companyId: number | undefined, handlers: { onLocation?: (p: unknown) => void; onAlert?: (p: unknown) => void }) {
  const ref = useRef(handlers);
  ref.current = handlers;

  useEffect(() => {
    const e = getEcho();
    if (!e || !companyId) return;
    const name = `company.${companyId}.tracking`;
    const channel = e.private(name);
    channel.listen('.location.updated', (p: unknown) => ref.current.onLocation?.(p));
    channel.listen('.alert.raised', (p: unknown) => ref.current.onAlert?.(p));
    return () => e.leave(name);
  }, [companyId]);
}
