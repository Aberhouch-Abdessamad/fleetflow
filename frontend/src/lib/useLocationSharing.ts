import { useCallback, useEffect, useRef, useState } from 'react';
import { postLocations } from '@/api/execution';
import { isApiError } from './api';

type Point = { latitude: number; longitude: number; recorded_at: string; speed_kmh: number | null; heading: number | null; accuracy_m: number | null };
export type SharingState = 'off' | 'requesting' | 'active' | 'denied' | 'unavailable' | 'error';

const QUEUE_KEY = (tripId: number) => `ff-gps-queue-${tripId}`;

/**
 * Shares the device position for a running trip, only after the driver turns
 * it on (and the browser grants permission). Points are batched; when offline
 * they are kept in local storage and sent once the connection is back.
 */
export function useLocationSharing(tripId: number, intervalSeconds = 15) {
  const [state, setState] = useState<SharingState>('off');
  const [lastSent, setLastSent] = useState<Date | null>(null);
  const [queued, setQueued] = useState(0);
  const watchId = useRef<number | null>(null);
  const lastCaptured = useRef(0);
  const queue = useRef<Point[]>([]);

  useEffect(() => {
    try {
      queue.current = JSON.parse(localStorage.getItem(QUEUE_KEY(tripId)) ?? '[]') as Point[];
      setQueued(queue.current.length);
    } catch {
      queue.current = [];
    }
  }, [tripId]);

  const persist = () => {
    try {
      localStorage.setItem(QUEUE_KEY(tripId), JSON.stringify(queue.current.slice(-500)));
    } catch {
      /* storage full or unavailable */
    }
    setQueued(queue.current.length);
  };

  const flush = useCallback(async () => {
    if (queue.current.length === 0 || !navigator.onLine) return;
    const batch = queue.current.slice(0, 100);
    try {
      await postLocations(tripId, batch);
      queue.current = queue.current.slice(batch.length);
      persist();
      setLastSent(new Date());
    } catch (e) {
      // The trip is no longer running: drop the queue and stop.
      if (isApiError(e) && (e.code === 'TRIP_NOT_RUNNING' || e.status === 403)) {
        queue.current = [];
        persist();
        stop();
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tripId]);

  const stop = useCallback(() => {
    if (watchId.current !== null) navigator.geolocation.clearWatch(watchId.current);
    watchId.current = null;
    setState('off');
  }, []);

  const start = useCallback(() => {
    if (!('geolocation' in navigator)) {
      setState('unavailable');
      return;
    }
    setState('requesting');
    watchId.current = navigator.geolocation.watchPosition(
      (pos) => {
        setState('active');
        const now = Date.now();
        if (now - lastCaptured.current < intervalSeconds * 1000) return;
        lastCaptured.current = now;
        queue.current.push({
          latitude: pos.coords.latitude,
          longitude: pos.coords.longitude,
          recorded_at: new Date(pos.timestamp).toISOString(),
          speed_kmh: pos.coords.speed !== null ? Math.round(pos.coords.speed * 3.6 * 10) / 10 : null,
          heading: pos.coords.heading !== null && !Number.isNaN(pos.coords.heading) ? Math.round(pos.coords.heading) : null,
          accuracy_m: pos.coords.accuracy ?? null,
        });
        persist();
        void flush();
      },
      (err) => setState(err.code === err.PERMISSION_DENIED ? 'denied' : 'error'),
      { enableHighAccuracy: true, maximumAge: 5000, timeout: 30000 },
    );
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [flush, intervalSeconds]);

  useEffect(() => {
    const online = () => void flush();
    window.addEventListener('online', online);
    const timer = window.setInterval(() => void flush(), 30_000);
    return () => {
      window.removeEventListener('online', online);
      window.clearInterval(timer);
      if (watchId.current !== null) navigator.geolocation.clearWatch(watchId.current);
    };
  }, [flush]);

  return { state, start, stop, lastSent, queued };
}

/** Current position once (used to geotag deliveries and incidents). */
export function currentPosition(): Promise<{ latitude: number; longitude: number } | null> {
  return new Promise((resolve) => {
    if (!('geolocation' in navigator)) return resolve(null);
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ latitude: p.coords.latitude, longitude: p.coords.longitude }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 },
    );
  });
}
