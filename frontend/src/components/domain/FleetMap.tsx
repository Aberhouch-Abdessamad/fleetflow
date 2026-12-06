import { useEffect, type ReactNode } from 'react';
import { Circle, MapContainer, Marker, Polyline, Popup, TileLayer, useMap, useMapEvents } from 'react-leaflet';
import L, { type LatLngExpression } from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { cn } from '@/lib/utils';

const TILE_URL = import.meta.env.VITE_MAP_TILE_URL ?? 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const ATTRIBUTION = import.meta.env.VITE_MAP_ATTRIBUTION ?? '&copy; OpenStreetMap contributors';

/** Vehicle marker: brand pin with heading arrow; demo points are hatched and labelled. */
export function vehicleIcon(label: string, opts: { demo?: boolean; stale?: boolean; heading?: number | null; selected?: boolean } = {}) {
  const bg = opts.stale ? '#9ca3af' : opts.selected ? '#2563eb' : '#15803d';
  const arrow = opts.heading !== null && opts.heading !== undefined
    ? `<div style="position:absolute;top:-9px;left:50%;transform:translateX(-50%) rotate(${opts.heading}deg);transform-origin:50% 21px;width:0;height:0;border-left:5px solid transparent;border-right:5px solid transparent;border-bottom:8px solid ${bg}"></div>` : '';
  return L.divIcon({
    className: '',
    iconSize: [0, 0],
    html: `<div style="position:relative;transform:translate(-50%,-50%);display:inline-flex;align-items:center;gap:4px;white-space:nowrap;padding:3px 8px;border-radius:999px;background:${bg};color:#fff;font:600 11px 'Plus Jakarta Sans Variable',sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.3);border:2px solid ${opts.demo ? '#d97706' : '#fff'};${opts.demo ? 'border-style:dashed;' : ''}">${arrow}${label}${opts.demo ? '<span style="background:#d97706;color:#fff;border-radius:4px;padding:0 3px;font-size:9px">DEMO</span>' : ''}</div>`,
  });
}

export const stopIcon = (n: number | string, done = false) =>
  L.divIcon({
    className: '',
    iconSize: [0, 0],
    html: `<div style="transform:translate(-50%,-50%);width:22px;height:22px;border-radius:999px;display:flex;align-items:center;justify-content:center;background:${done ? '#15803d' : '#fff'};color:${done ? '#fff' : '#15803d'};border:2px solid #15803d;font:700 11px sans-serif">${n}</div>`,
  });

function FitBounds({ points }: { points: [number, number][] }) {
  const map = useMap();
  const key = points.map((p) => p.join(',')).join('|');
  useEffect(() => {
    if (points.length === 0) return;
    if (points.length === 1) map.setView(points[0] as LatLngExpression, 13);
    else map.fitBounds(L.latLngBounds(points), { padding: [40, 40], maxZoom: 15 });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);
  return null;
}

interface FleetMapProps {
  children?: ReactNode;
  fit?: [number, number][];
  className?: string;
  center?: [number, number];
}

export function FleetMap({ children, fit = [], className, center = [33.5731, -7.5898] }: FleetMapProps) {
  return (
    // `isolate` keeps Leaflet's internal z-indexes (400–1000) inside the map,
    // so modals, menus and toasts always render above it.
    <div className={cn('fleet-map relative isolate z-0 overflow-hidden rounded-[var(--radius-card)] border border-line', className)}>
      <MapContainer center={center} zoom={7} scrollWheelZoom className="h-full w-full" attributionControl>
        <TileLayer url={TILE_URL} attribution={ATTRIBUTION} />
        <FitBounds points={fit} />
        {children}
      </MapContainer>
    </div>
  );
}

/** Calls `onPick` with the clicked position (for choosing a location on the map); zooms in on the first pick. */
export function MapClickPicker({ onPick, zoomTo = 14 }: { onPick: (lat: number, lng: number) => void; zoomTo?: number }) {
  const map = useMapEvents({
    click: (e) => {
      onPick(e.latlng.lat, e.latlng.lng);
      if (map.getZoom() < zoomTo - 1) map.setView(e.latlng, zoomTo);
    },
  });
  return null;
}

export { Circle, Marker, Polyline, Popup };
