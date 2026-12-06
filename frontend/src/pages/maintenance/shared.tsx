import { useState } from 'react';
import { useCreateMaintenanceRequest, useWorkshops } from '@/api/maintenance';
import { useVehicles } from '@/api/fleet';
import { Button } from '@/components/ui/Button';
import { Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { MAINTENANCE_TYPES, type MaintenanceRequestItem, type MaintenanceType } from '@/types/models';

export const MAINT_TONES = {
  REQUESTED: 'warning', APPROVED: 'neutral', IN_PROGRESS: 'info', COMPLETED: 'success', REJECTED: 'danger', CANCELLED: 'neutral',
  LOW: 'neutral', NORMAL: 'neutral', HIGH: 'warning', URGENT: 'danger',
  ok: 'success', due_soon: 'warning', overdue: 'danger', inactive: 'neutral',
} as const;

export const typeLabel = (t: MaintenanceType | string) => MAINTENANCE_TYPES.find((x) => x.value === t)?.label ?? t;

export const PRIORITIES = [
  { value: 'LOW', label: 'Low' }, { value: 'NORMAL', label: 'Normal' }, { value: 'HIGH', label: 'High' }, { value: 'URGENT', label: 'Urgent' },
];

export function NewRequestModal({ vehicleId, onClose, onSaved }: { vehicleId?: number; onClose: () => void; onSaved?: (r: MaintenanceRequestItem) => void }) {
  const create = useCreateMaintenanceRequest();
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const workshops = useWorkshops();
  const toast = useToast();
  const [v, setV] = useState({ vehicle_id: vehicleId?.toString() ?? '', maintenance_type: 'REGULAR_SERVICE', priority: 'NORMAL', description: '', workshop_id: '', assigned_mechanic: '', scheduled_date: '' });
  const [error, setError] = useState<string>();
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });

  const send = async () => {
    setError(undefined);
    try {
      const r = await create.mutateAsync({
        vehicle_id: Number(v.vehicle_id), maintenance_type: v.maintenance_type, priority: v.priority, description: v.description,
        workshop_id: v.workshop_id ? Number(v.workshop_id) : null, assigned_mechanic: v.assigned_mechanic || null, scheduled_date: v.scheduled_date || null,
      });
      toast.success(`Request ${r.reference} created`);
      onSaved?.(r);
      onClose();
    } catch (e) {
      setError(isApiError(e) ? e.message : 'Failed');
    }
  };

  return (
    <Modal open onClose={onClose} locked={create.isPending} title="New maintenance request" size="lg"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={create.isPending} disabled={!v.vehicle_id || v.description.trim().length < 3} onClick={() => void send()}>Create</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        <Select containerClassName="sm:col-span-2" label="Vehicle" required placeholder="Select…" value={v.vehicle_id} onChange={set('vehicle_id')} options={(vehicles.data?.data ?? []).map((x) => ({ value: x.id, label: `${x.registration_number} · ${x.name}` }))} />
        <Select label="Type" value={v.maintenance_type} onChange={set('maintenance_type')} options={MAINTENANCE_TYPES} />
        <Select label="Priority" value={v.priority} onChange={set('priority')} options={PRIORITIES} />
        <Textarea containerClassName="sm:col-span-2" label="Description" required rows={3} value={v.description} onChange={set('description')} />
        <Select label="Workshop" placeholder="Not decided" value={v.workshop_id} onChange={set('workshop_id')} options={(workshops.data ?? []).map((w) => ({ value: w.id, label: w.name }))} />
        <Input label="Mechanic" value={v.assigned_mechanic} onChange={set('assigned_mechanic')} />
        <Input label="Planned date" type="date" value={v.scheduled_date} onChange={set('scheduled_date')} />
        {error && <p className="text-sm text-danger sm:col-span-2">{error}</p>}
      </div>
    </Modal>
  );
}
