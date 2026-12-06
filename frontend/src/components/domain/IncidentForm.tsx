import { useState } from 'react';
import { Camera, MapPin } from 'lucide-react';
import { useReportIncident } from '@/api/execution';
import { Button } from '@/components/ui/Button';
import { Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { currentPosition } from '@/lib/useLocationSharing';

export function IncidentForm({ tripId, vehicleId, onClose }: { tripId?: number; vehicleId?: number; onClose: () => void }) {
  const report = useReportIncident();
  const toast = useToast();
  const [type, setType] = useState('BREAKDOWN');
  const [severity, setSeverity] = useState('MEDIUM');
  const [description, setDescription] = useState('');
  const [photos, setPhotos] = useState<File[]>([]);
  const [withLocation, setWithLocation] = useState(true);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  const submit = async () => {
    const form = new FormData();
    form.append('type', type);
    form.append('severity', severity);
    form.append('description', description);
    if (tripId) form.append('trip_id', String(tripId));
    if (vehicleId) form.append('vehicle_id', String(vehicleId));
    photos.forEach((p) => form.append('photos[]', p));
    if (withLocation) {
      const pos = await currentPosition();
      if (pos) {
        form.append('latitude', String(pos.latitude));
        form.append('longitude', String(pos.longitude));
      }
    }
    try {
      const incident = await report.mutateAsync(form);
      toast.success(`Incident ${incident.reference} reported`, type === 'BREAKDOWN' ? 'Dispatch and the workshop have been alerted.' : undefined);
      onClose();
    } catch (e) {
      if (isApiError(e)) setErrors(e.errors);
      toast.apiError(e);
    }
  };

  return (
    <Modal open onClose={onClose} locked={report.isPending} title="Report an incident"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button variant="danger" loading={report.isPending} disabled={description.trim().length < 5} onClick={() => void submit()}>Report</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        <Select label="Type" value={type} onChange={(e) => setType(e.target.value)} error={errors.type?.[0]}
          options={['BREAKDOWN', 'ACCIDENT', 'DAMAGE', 'DELAY', 'THEFT', 'OTHER'].map((t) => ({ value: t, label: t.charAt(0) + t.slice(1).toLowerCase() }))} />
        <Select label="Severity" value={severity} onChange={(e) => setSeverity(e.target.value)} error={errors.severity?.[0]}
          options={['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'].map((t) => ({ value: t, label: t.charAt(0) + t.slice(1).toLowerCase() }))} />
        <div className="sm:col-span-2"><Textarea label="What happened?" required value={description} onChange={(e) => setDescription(e.target.value)} error={errors.description?.[0]} /></div>
        <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm font-medium">
          <Camera className="h-4 w-4" /> {photos.length ? `${photos.length} photo(s)` : 'Add photos'}
          <input type="file" accept="image/*" capture="environment" multiple className="sr-only" onChange={(e) => setPhotos((p) => [...p, ...Array.from(e.target.files ?? [])].slice(0, 6))} />
        </label>
        <label className="inline-flex items-center gap-2 text-sm">
          <input type="checkbox" checked={withLocation} onChange={(e) => setWithLocation(e.target.checked)} /> <MapPin className="h-4 w-4" /> Attach my current location
        </label>
      </div>
    </Modal>
  );
}
