import { useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { BellRing, Check, Clock, Gauge, Navigation, Radio, Trash2, Plus } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { usePermission } from '@/auth/usePermission';
import { useAcknowledgeAlert, useDeleteGeofence, useGeofences, useLiveVehicles, useSaveGeofence, useTrackingAlerts, useTripTrail } from '@/api/execution';
import { Circle, FleetMap, MapClickPicker, Marker, Polyline, Popup, vehicleIcon } from '@/components/domain/FleetMap';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { Checkbox, Input } from '@/components/ui/Form';
import { Tabs } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { realtimeEnabled, useTrackingChannel } from '@/lib/realtime';
import { cn, timeAgo } from '@/lib/utils';

function GeofencePanel() {
  const canManage = usePermission('trips.manage');
  const { data } = useGeofences();
  const save = useSaveGeofence();
  const del = useDeleteGeofence();
  const toast = useToast();
  const [form, setForm] = useState<{ name: string; latitude: string; longitude: string; radius_m: string; alert_on_enter: boolean; alert_on_exit: boolean } | null>(null);

  return (
    <Card>
      <CardHeader title="Geofences" description="Circular zones that raise an alert when a vehicle enters or leaves them."
        actions={canManage && <Button size="sm" icon={<Plus className="h-4 w-4" />} onClick={() => setForm({ name: '', latitude: '', longitude: '', radius_m: '500', alert_on_enter: true, alert_on_exit: true })}>New geofence</Button>} />
      <div className="grid gap-0 lg:grid-cols-2">
        <FleetMap className="h-[420px] rounded-none border-0 border-r" fit={(data ?? []).map((g) => [g.latitude, g.longitude])}>
          {(data ?? []).map((g) => <Circle key={g.id} center={[g.latitude, g.longitude]} radius={g.radius_m} pathOptions={{ color: '#2563eb', fillOpacity: 0.15 }}><Popup>{g.name}</Popup></Circle>)}
        </FleetMap>
        {!data?.length ? <EmptyState title="No geofences" description="Add depots, customer sites or restricted areas." /> : (
          <ul className="divide-y divide-line">
            {data.map((g) => (
              <li key={g.id} className="flex items-center gap-3 px-5 py-3 text-sm">
                <div className="flex-1"><div className="font-semibold">{g.name}</div><div className="text-xs text-ink-faint">{g.radius_m} m · {[g.alert_on_enter && 'enter', g.alert_on_exit && 'exit'].filter(Boolean).join(' & ') || 'no alerts'}</div></div>
                {canManage && <Button variant="ghost" size="icon" aria-label={`Delete ${g.name}`} onClick={() => del.mutate(g.id, { onError: (e) => toast.apiError(e) })}><Trash2 className="h-4 w-4" /></Button>}
              </li>
            ))}
          </ul>
        )}
      </div>
      {form && (() => {
        const lat = Number(form.latitude);
        const lng = Number(form.longitude);
        const radius = Number(form.radius_m);
        const hasPoint = form.latitude !== '' && form.longitude !== '' && Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180;
        const valid = form.name.trim() !== '' && hasPoint && radius >= 50;
        return (
          <Modal open onClose={() => setForm(null)} title="New geofence" description="Click the map to place the centre, then set the radius." size="lg" locked={save.isPending}
            footer={<>
              <Button variant="secondary" onClick={() => setForm(null)}>Cancel</Button>
              <Button loading={save.isPending} disabled={!valid} onClick={() => save.mutate({ input: { name: form.name.trim(), latitude: lat, longitude: lng, radius_m: radius, alert_on_enter: form.alert_on_enter, alert_on_exit: form.alert_on_exit, is_active: true } }, { onSuccess: () => { toast.success('Geofence saved'); setForm(null); }, onError: (e) => toast.apiError(e) })}>Save geofence</Button>
            </>}>
            <div className="space-y-4">
              <Input label="Name" required placeholder="e.g. Casablanca depot" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
              <div>
                <FleetMap className="h-64 cursor-crosshair" fit={hasPoint ? [] : (data ?? []).map((g) => [g.latitude, g.longitude])} {...(hasPoint ? { center: [lat, lng] as [number, number] } : {})}>
                  <MapClickPicker onPick={(la, ln) => setForm((f) => (f ? { ...f, latitude: la.toFixed(6), longitude: ln.toFixed(6) } : f))} />
                  {(data ?? []).map((g) => <Circle key={g.id} center={[g.latitude, g.longitude]} radius={g.radius_m} pathOptions={{ color: '#9ca3af', fillOpacity: 0.08, weight: 1 }} />)}
                  {hasPoint && <Circle center={[lat, lng]} radius={radius > 0 ? radius : 0} pathOptions={{ color: '#15803d', fillOpacity: 0.18 }} />}
                </FleetMap>
                <p className="mt-1.5 text-xs text-ink-faint">{hasPoint ? 'Click elsewhere to move the centre.' : 'Click on the map to choose the centre of the zone.'} Existing geofences are shown in gray.</p>
              </div>
              <div className="grid gap-4 sm:grid-cols-3">
                <Input label="Latitude" inputMode="decimal" value={form.latitude} onChange={(e) => setForm({ ...form, latitude: e.target.value })} />
                <Input label="Longitude" inputMode="decimal" value={form.longitude} onChange={(e) => setForm({ ...form, longitude: e.target.value })} />
                <Input label="Radius (m)" type="number" min={50} step={50} hint="At least 50 m" value={form.radius_m} onChange={(e) => setForm({ ...form, radius_m: e.target.value })} />
              </div>
              <div className="flex flex-wrap gap-6">
                <Checkbox label="Alert when a vehicle enters" checked={form.alert_on_enter} onChange={(e) => setForm({ ...form, alert_on_enter: e.target.checked })} />
                <Checkbox label="Alert when a vehicle leaves" checked={form.alert_on_exit} onChange={(e) => setForm({ ...form, alert_on_exit: e.target.checked })} />
              </div>
            </div>
          </Modal>
        );
      })()}
    </Card>
  );
}

export default function LiveTrackingPage() {
  const user = useCurrentUser();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const [view, setView] = useState<'map' | 'geofences'>('map');
  const selected = params.get('trip') ? Number(params.get('trip')) : null;
  const live = realtimeEnabled();
  const vehicles = useLiveVehicles(live ? 60_000 : 15_000);
  const trail = useTripTrail(selected, live ? false : 15_000);
  const alerts = useTrackingAlerts({ open: true }, live ? 60_000 : 30_000);
  const ack = useAcknowledgeAlert();

  useTrackingChannel(user.company?.id, {
    onLocation: () => {
      void qc.invalidateQueries({ queryKey: ['tracking', 'live'] });
      if (selected) void qc.invalidateQueries({ queryKey: ['tracking', 'trail', selected] });
    },
    onAlert: () => void qc.invalidateQueries({ queryKey: ['tracking', 'alerts'] }),
  });

  const rows = vehicles.data ?? [];
  const located = rows.filter((r) => r.location);
  const fit = useMemo<[number, number][]>(() => {
    if (selected && trail.data) {
      const pts = trail.data.points.map((p) => [p[0], p[1]] as [number, number]);
      return [...pts, ...trail.data.planned_route];
    }
    return located.map((r) => [r.location!.latitude, r.location!.longitude]);
  }, [selected, trail.data, located]);

  const select = (tripId: number | null) => setParams(tripId ? { trip: String(tripId) } : {}, { replace: true });

  return (
    <>
      <PageHeader title="Live tracking" description="Positions shared by drivers' devices during running trips."
        actions={<Badge tone={live ? 'success' : 'neutral'} dot>{live ? 'Real-time' : 'Refreshing every 15 s'}</Badge>} />
      <Tabs variant="underline" className="mb-6" value={view} onChange={setView} items={[{ value: 'map', label: 'Live map' }, { value: 'geofences', label: 'Geofences' }]} />

      {view === 'geofences' ? <GeofencePanel /> : (
        <div className="grid gap-6 2xl:grid-cols-[minmax(0,1fr)_380px]">
          <div className="space-y-3">
            {trail.data?.has_demo_points && (
              <div className="rounded-xl border border-dashed border-warning/50 bg-warning-soft px-4 py-2 text-sm text-warning">This trip contains simulated demonstration positions (marked DEMO). They are not real vehicle locations.</div>
            )}
            <FleetMap className="h-[620px]" fit={fit}>
              {selected && trail.data && (
                <>
                  {trail.data.planned_route.length > 1 && <Polyline positions={trail.data.planned_route} pathOptions={{ color: '#9ca3af', dashArray: '6 8', weight: 3 }} />}
                  {trail.data.points.length > 1 && <Polyline positions={trail.data.points.map((p) => [p[0], p[1]] as [number, number])} pathOptions={{ color: trail.data.has_demo_points ? '#d97706' : '#15803d', weight: 4 }} />}
                </>
              )}
              {located.map((r) => (
                <Marker key={r.trip.id} position={[r.location!.latitude, r.location!.longitude]}
                  icon={vehicleIcon(r.vehicle?.registration_number ?? r.trip.reference, { demo: r.location!.is_demo, stale: r.location!.is_stale, heading: r.location!.heading, selected: r.trip.id === selected })}
                  eventHandlers={{ click: () => select(r.trip.id) }}>
                  <Popup>
                    <strong>{r.trip.reference}</strong><br />{r.driver?.full_name}<br />{r.location!.speed_kmh !== null ? `${Math.round(r.location!.speed_kmh)} km/h · ` : ''}{timeAgo(r.location!.recorded_at)}
                    {r.location!.is_demo && <><br /><em>Demonstration data</em></>}
                  </Popup>
                </Marker>
              ))}
            </FleetMap>
          </div>

          <div className="space-y-4">
            <Card>
              <CardHeader title={`Active trips (${rows.length})`} actions={selected && <Button size="sm" variant="ghost" onClick={() => select(null)}>Show all</Button>} />
              {rows.length === 0 ? <EmptyState icon={<Navigation className="h-5 w-5" />} title="No trips under way" /> : (
                <ul className="max-h-[340px] divide-y divide-line overflow-y-auto">
                  {rows.map((r) => (
                    <li key={r.trip.id}>
                      <button type="button" onClick={() => select(r.trip.id)} className={cn('flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-surface-muted', selected === r.trip.id && 'bg-accent-soft/60')}>
                        <Radio className={cn('mt-0.5 h-4 w-4', !r.location ? 'text-ink-faint' : r.location.is_stale ? 'text-warning' : 'text-success')} />
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center gap-2 text-sm font-semibold">{r.vehicle?.registration_number} <DomainStatus status={r.trip.status} />{r.location?.is_demo && <Badge tone="warning">Demo</Badge>}</div>
                          <div className="truncate text-xs text-ink-muted">{r.trip.reference} · {r.driver?.full_name} → {r.trip.destination_address}</div>
                          <div className="mt-0.5 flex gap-3 text-xs text-ink-faint">
                            {r.location ? <><span className="inline-flex items-center gap-1"><Gauge className="h-3 w-3" />{r.location.speed_kmh !== null ? `${Math.round(r.location.speed_kmh)} km/h` : '—'}</span><span className="inline-flex items-center gap-1"><Clock className="h-3 w-3" />{timeAgo(r.location.recorded_at)}</span></> : 'No position shared yet'}
                          </div>
                        </div>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
              {selected && <div className="border-t border-line px-4 py-2 text-right"><Link to={`/app/trips/${selected}`} className="text-sm font-semibold text-accent hover:underline">Open trip →</Link></div>}
            </Card>

            <Card>
              <CardHeader title={<span className="flex items-center gap-2"><BellRing className="h-4 w-4 text-warning" /> Open alerts</span>} />
              {!alerts.data?.data.length ? <p className="px-5 py-4 text-sm text-ink-faint">No unacknowledged alerts.</p> : (
                <ul className="max-h-[320px] divide-y divide-line overflow-y-auto">
                  {alerts.data.data.map((a) => (
                    <li key={a.id} className="flex items-start gap-3 px-4 py-3 text-sm">
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-2 font-semibold">{a.type.replace(/_/g, ' ').toLowerCase().replace(/^./, (c) => c.toUpperCase())}{a.is_demo && <Badge tone="warning">Demo</Badge>}{a.resolved_at && <Badge tone="success">Resolved</Badge>}</div>
                        <div className="text-xs text-ink-muted">{a.message}</div>
                        <div className="text-[11px] text-ink-faint">{a.trip?.reference} · {timeAgo(a.occurred_at)}</div>
                      </div>
                      <Button size="icon" variant="ghost" aria-label="Acknowledge" onClick={() => ack.mutate(a.id)}><Check className="h-4 w-4" /></Button>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>
        </div>
      )}
    </>
  );
}
