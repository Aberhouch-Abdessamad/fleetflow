import { useEffect, useState } from 'react';
import { AlertTriangle, Camera, CheckCircle2, Clock, Flag, MapPinCheck, Navigation, Play, Radio, RadioTower, WifiOff, XCircle } from 'lucide-react';
import { useDriverTripAction, useRecordDelivery } from '@/api/execution';
import { IncidentForm } from '@/components/domain/IncidentForm';
import { InspectionChecklist } from '@/components/domain/InspectionChecklist';
import { SignaturePad } from '@/components/domain/SignaturePad';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody } from '@/components/ui/Card';
import { Input, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { currentPosition, useLocationSharing } from '@/lib/useLocationSharing';
import { cn, timeAgo } from '@/lib/utils';
import type { Trip, TripStop } from '@/types/models';

function useOnline() {
  const [online, setOnline] = useState(navigator.onLine);
  useEffect(() => {
    const on = () => setOnline(true);
    const off = () => setOnline(false);
    window.addEventListener('online', on);
    window.addEventListener('offline', off);
    return () => {
      window.removeEventListener('online', on);
      window.removeEventListener('offline', off);
    };
  }, []);
  return online;
}

function DeliveryModal({ trip, stop, onClose }: { trip: Trip; stop: TripStop; onClose: () => void }) {
  const record = useRecordDelivery(trip.id);
  const toast = useToast();
  const [result, setResult] = useState<'DELIVERED' | 'FAILED'>('DELIVERED');
  const [recipient, setRecipient] = useState(stop.contact_name ?? '');
  const [reason, setReason] = useState('');
  const [notes, setNotes] = useState('');
  const [photos, setPhotos] = useState<File[]>([]);
  const [signature, setSignature] = useState<string | null>(null);
  const [error, setError] = useState<string>();

  const canSubmit = result === 'DELIVERED' ? recipient.trim() !== '' && (photos.length > 0 || signature !== null) : reason.trim().length >= 3;

  const submit = async () => {
    setError(undefined);
    const form = new FormData();
    form.append('result', result);
    if (result === 'DELIVERED') form.append('recipient_name', recipient);
    else form.append('failure_reason', reason);
    if (notes) form.append('notes', notes);
    if (signature && result === 'DELIVERED') form.append('signature', signature);
    photos.forEach((p) => form.append('photos[]', p));
    const pos = await currentPosition();
    if (pos) {
      form.append('latitude', String(pos.latitude));
      form.append('longitude', String(pos.longitude));
    }
    try {
      await record.mutateAsync({ stopId: stop.id, form });
      toast.success(result === 'DELIVERED' ? 'Delivery recorded' : 'Failed delivery recorded');
      onClose();
    } catch (e) {
      setError(isApiError(e) ? [e.message, ...Object.values(e.errors).flat()].join(' ') : 'Could not save. Check your connection and try again.');
    }
  };

  return (
    <Modal open onClose={onClose} locked={record.isPending} title={`Stop ${stop.sequence}: delivery`} description={stop.address}
      footer={<Button size="lg" className="w-full" loading={record.isPending} disabled={!canSubmit} onClick={() => void submit()}>Confirm {result === 'DELIVERED' ? 'delivery' : 'failed delivery'}</Button>}>
      <div className="space-y-4">
        <div className="grid grid-cols-2 gap-2">
          {(['DELIVERED', 'FAILED'] as const).map((r) => (
            <button key={r} type="button" aria-pressed={result === r} onClick={() => setResult(r)}
              className={cn('flex items-center justify-center gap-2 rounded-xl border py-3 text-sm font-semibold', result === r ? (r === 'DELIVERED' ? 'border-success bg-success-soft text-success' : 'border-danger bg-danger-soft text-danger') : 'border-line text-ink-muted')}>
              {r === 'DELIVERED' ? <CheckCircle2 className="h-5 w-5" /> : <XCircle className="h-5 w-5" />} {r === 'DELIVERED' ? 'Delivered' : 'Not delivered'}
            </button>
          ))}
        </div>
        {result === 'DELIVERED' ? (
          <>
            <Input label="Received by" required value={recipient} onChange={(e) => setRecipient(e.target.value)} />
            <div><div className="mb-1.5 text-[13px] font-semibold">Signature</div><SignaturePad onChange={setSignature} /></div>
          </>
        ) : (
          <Textarea label="Why was it not delivered?" required placeholder="Customer absent, address closed, refused…" value={reason} onChange={(e) => setReason(e.target.value)} />
        )}
        <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm font-medium">
          <Camera className="h-4 w-4" /> {photos.length ? `${photos.length} photo(s)` : 'Take photo'}
          <input type="file" accept="image/*" capture="environment" multiple className="sr-only" onChange={(e) => setPhotos((p) => [...p, ...Array.from(e.target.files ?? [])].slice(0, 6))} />
        </label>
        {result === 'DELIVERED' && <p className="text-xs text-ink-faint">Proof of delivery: a signature or at least one photo is required.</p>}
        <Textarea label="Notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
        {error && <p role="alert" className="text-sm font-medium text-danger">{error}</p>}
      </div>
    </Modal>
  );
}

function LocationSharingBar({ tripId }: { tripId: number }) {
  const sharing = useLocationSharing(tripId);
  const online = useOnline();
  const labels = { off: 'Location sharing is off', requesting: 'Waiting for location permission…', active: 'Sharing location with dispatch', denied: 'Location permission denied — enable it in your browser settings', unavailable: 'This device cannot share location', error: 'Location temporarily unavailable' } as const;
  return (
    <div className={cn('flex items-center gap-3 rounded-xl border p-3 text-sm', sharing.state === 'active' ? 'border-success/30 bg-success-soft' : 'border-line bg-surface')}>
      {sharing.state === 'active' ? <RadioTower className="h-5 w-5 text-success" /> : <Radio className="h-5 w-5 text-ink-faint" />}
      <div className="min-w-0 flex-1">
        <div className="font-semibold">{labels[sharing.state]}</div>
        <div className="text-xs text-ink-muted">
          {!online && <span className="mr-2 inline-flex items-center gap-1 text-warning"><WifiOff className="h-3 w-3" /> Offline</span>}
          {sharing.queued > 0 && `${sharing.queued} position(s) waiting to send · `}
          {sharing.lastSent ? `Last sent ${timeAgo(sharing.lastSent.toISOString())}` : 'Shared only while this trip is running.'}
        </div>
      </div>
      {sharing.state === 'active' || sharing.state === 'requesting'
        ? <Button size="sm" variant="secondary" onClick={sharing.stop}>Stop</Button>
        : <Button size="sm" onClick={sharing.start} disabled={sharing.state === 'unavailable'}>Share</Button>}
    </div>
  );
}

export function DriverTripExecution({ trip }: { trip: Trip }) {
  const action = useDriverTripAction(trip.id);
  const toast = useToast();
  const [modal, setModal] = useState<'pre' | 'post' | 'start' | 'finish' | 'delay' | 'incident' | null>(null);
  const [stop, setStop] = useState<TripStop | null>(null);
  const [mileage, setMileage] = useState('');
  const [text, setText] = useState('');
  const [eta, setEta] = useState('');
  const [err, setErr] = useState<string>();

  const running = trip.status === 'IN_PROGRESS' || trip.status === 'DELAYED';
  const preDone = trip.pre_trip_inspection && trip.pre_trip_inspection.status !== 'FAILED';
  const preFailed = trip.pre_trip_inspection?.status === 'FAILED';
  const pending = (trip.deliveries ?? []).filter((d) => d.status === 'PENDING').length;

  const run = async (a: Parameters<typeof action.mutateAsync>[0], success: string) => {
    setErr(undefined);
    try {
      await action.mutateAsync(a);
      toast.success(success);
      setModal(null);
      setMileage('');
      setText('');
    } catch (e) {
      setErr(isApiError(e) ? [e.message, ...Object.values(e.errors).flat()].join(' ') : 'Failed');
    }
  };

  if (trip.status === 'ACCEPTED') {
    return (
      <Card>
        <CardBody className="space-y-3">
          <h2 className="font-semibold">Before departure</h2>
          <div className="flex items-center gap-3 text-sm">
            {preDone ? <CheckCircle2 className="h-5 w-5 text-success" /> : preFailed ? <XCircle className="h-5 w-5 text-danger" /> : <span className="h-5 w-5 rounded-full border-2 border-line-strong" />}
            <span className="flex-1">Pre-trip inspection</span>
            {trip.pre_trip_inspection ? <DomainStatus status={trip.pre_trip_inspection.status} /> : <Button size="sm" onClick={() => setModal('pre')}>Start check</Button>}
          </div>
          {preFailed && <p className="rounded-xl bg-danger-soft p-3 text-sm text-danger">The vehicle failed inspection and cannot be used. Your dispatcher has been notified.</p>}
          <Button size="lg" className="w-full" icon={<Play className="h-5 w-5" />} disabled={preFailed} onClick={() => setModal('start')}>Start trip</Button>
        </CardBody>
        {modal === 'pre' && (
          <Modal open onClose={() => setModal(null)} title="Pre-trip inspection" size="lg">
            <InspectionChecklist type="PRE_TRIP" tripId={trip.id} onDone={() => setModal(null)} />
          </Modal>
        )}
        {modal === 'start' && (
          <Modal open onClose={() => setModal(null)} locked={action.isPending} title="Start trip"
            footer={<Button size="lg" className="w-full" loading={action.isPending} disabled={!mileage} onClick={() => void run({ action: 'start', departure_mileage: Number(mileage) }, 'Trip started — drive safely')}>Start</Button>}>
            <Input label="Odometer at departure (km)" type="number" inputMode="numeric" value={mileage} onChange={(e) => setMileage(e.target.value)} error={err} />
          </Modal>
        )}
      </Card>
    );
  }

  if (!running) return null;

  const stops = trip.stops ?? [];
  const next = stops.find((s) => s.status === 'PENDING' || s.status === 'ARRIVED');

  return (
    <div className="space-y-3">
      <LocationSharingBar tripId={trip.id} />
      {trip.status === 'DELAYED' && (
        <div className="flex items-center gap-3 rounded-xl border border-warning/30 bg-warning-soft p-3 text-sm text-warning">
          <Clock className="h-5 w-5" /><span className="flex-1">Delayed{trip.status_reason ? `: ${trip.status_reason}` : ''}</span>
          <Button size="sm" variant="secondary" loading={action.isPending} onClick={() => void run({ action: 'resume' }, 'Back on schedule')}>Resume</Button>
        </div>
      )}

      {next && (
        <Card className="border-accent">
          <CardBody>
            <div className="text-xs font-medium text-accent">Next stop · {next.sequence}</div>
            <div className="mt-1 font-semibold">{next.address}</div>
            <div className="mt-3 grid grid-cols-2 gap-2">
              <a href={`https://www.google.com/maps/dir/?api=1&destination=${next.latitude !== null ? `${next.latitude},${next.longitude}` : encodeURIComponent(next.address)}`} target="_blank" rel="noreferrer">
                <Button variant="secondary" className="w-full" icon={<Navigation className="h-4 w-4" />}>Navigate</Button>
              </a>
              {next.status === 'PENDING'
                ? <Button icon={<MapPinCheck className="h-4 w-4" />} loading={action.isPending} onClick={() => void run({ action: 'arrive', stopId: next.id }, 'Arrival recorded')}>I've arrived</Button>
                : <Button icon={<CheckCircle2 className="h-4 w-4" />} onClick={() => setStop(next)}>Record delivery</Button>}
            </div>
          </CardBody>
        </Card>
      )}

      <div className="grid grid-cols-2 gap-2">
        <Button variant="secondary" icon={<Clock className="h-4 w-4" />} onClick={() => setModal('delay')} disabled={trip.status === 'DELAYED'}>Report delay</Button>
        <Button variant="danger-soft" icon={<AlertTriangle className="h-4 w-4" />} onClick={() => setModal('incident')}>Incident</Button>
      </div>

      <Card>
        <CardBody className="space-y-3">
          <h2 className="font-semibold">Finish</h2>
          <div className="flex items-center gap-3 text-sm">
            {pending === 0 ? <CheckCircle2 className="h-5 w-5 text-success" /> : <span className="h-5 w-5 rounded-full border-2 border-line-strong" />}
            <span className="flex-1">All deliveries recorded</span><span className="tabular text-ink-muted">{pending} left</span>
          </div>
          <div className="flex items-center gap-3 text-sm">
            {trip.post_trip_inspection ? <CheckCircle2 className="h-5 w-5 text-success" /> : <span className="h-5 w-5 rounded-full border-2 border-line-strong" />}
            <span className="flex-1">Post-trip inspection</span>
            {trip.post_trip_inspection ? <DomainStatus status={trip.post_trip_inspection.status} /> : <Button size="sm" variant="secondary" onClick={() => setModal('post')}>Start check</Button>}
          </div>
          <Button size="lg" className="w-full" icon={<Flag className="h-5 w-5" />} disabled={pending > 0} onClick={() => setModal('finish')}>Finish trip</Button>
        </CardBody>
      </Card>

      {stop && <DeliveryModal trip={trip} stop={stop} onClose={() => setStop(null)} />}
      {modal === 'incident' && <IncidentForm tripId={trip.id} onClose={() => setModal(null)} />}
      {modal === 'post' && (
        <Modal open onClose={() => setModal(null)} title="Post-trip inspection" size="lg">
          <InspectionChecklist type="POST_TRIP" tripId={trip.id} onDone={() => setModal(null)} />
        </Modal>
      )}
      {modal === 'delay' && (
        <Modal open onClose={() => setModal(null)} locked={action.isPending} title="Report a delay"
          footer={<Button className="w-full" loading={action.isPending} disabled={text.trim().length < 3} onClick={() => void run({ action: 'delay', reason: text, expected_arrival_at: eta ? new Date(eta).toISOString() : null }, 'Dispatch has been informed')}>Report delay</Button>}>
          <div className="space-y-3">
            <Textarea label="Reason" required value={text} onChange={(e) => setText(e.target.value)} placeholder="Traffic, loading wait, weather…" />
            <Input label="New estimated arrival" type="datetime-local" value={eta} onChange={(e) => setEta(e.target.value)} />
            {err && <p className="text-sm text-danger">{err}</p>}
          </div>
        </Modal>
      )}
      {modal === 'finish' && (
        <Modal open onClose={() => setModal(null)} locked={action.isPending} title="Finish trip"
          footer={<Button size="lg" className="w-full" loading={action.isPending} disabled={!mileage} onClick={() => void run({ action: 'finish', arrival_mileage: Number(mileage), notes: text || null }, 'Trip completed — thank you')}>Finish</Button>}>
          <div className="space-y-3">
            <Input label="Odometer at arrival (km)" type="number" inputMode="numeric" min={trip.departure_mileage ?? 0} value={mileage} onChange={(e) => setMileage(e.target.value)} hint={`Departure: ${trip.departure_mileage?.toLocaleString()} km`} />
            <Textarea label="Notes / damages to report" value={text} onChange={(e) => setText(e.target.value)} />
            {err && <p role="alert" className="text-sm text-danger">{err}</p>}
          </div>
        </Modal>
      )}
    </div>
  );
}
