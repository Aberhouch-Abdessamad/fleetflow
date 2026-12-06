import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { CalendarClock, Pencil, Plus, Trash2 } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useDeleteSchedule, useMaintenanceSchedules, useSaveSchedule } from '@/api/maintenance';
import { useVehicles } from '@/api/fleet';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DataTable } from '@/components/ui/DataTable';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDate, formatNumber } from '@/lib/utils';
import { MAINTENANCE_TYPES, type MaintenanceScheduleItem } from '@/types/models';
import { MAINT_TONES, typeLabel } from './shared';

function ScheduleForm({ schedule, onClose }: { schedule: MaintenanceScheduleItem | null; onClose: () => void }) {
  const save = useSaveSchedule();
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const toast = useToast();
  const [v, setV] = useState({
    vehicle_id: schedule?.vehicle?.id.toString() ?? '', maintenance_type: schedule?.maintenance_type ?? 'REGULAR_SERVICE', source: schedule?.source ?? 'COMPANY',
    interval_km: schedule?.interval_km?.toString() ?? '', interval_days: schedule?.interval_days?.toString() ?? '',
    last_performed_km: schedule?.last_performed_km?.toString() ?? '', last_performed_on: schedule?.last_performed_on ?? '',
    notes: schedule?.notes ?? '', is_active: schedule?.is_active ?? true,
  });
  const [error, setError] = useState<string>();
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });
  const num = (s: string) => (s === '' ? null : Number(s));

  const send = async () => {
    setError(undefined);
    try {
      await save.mutateAsync({
        ...(schedule ? { id: schedule.id } : {}),
        input: {
          ...(schedule ? {} : { vehicle_id: Number(v.vehicle_id) }), maintenance_type: v.maintenance_type, source: v.source,
          interval_km: num(v.interval_km), interval_days: num(v.interval_days), last_performed_km: num(v.last_performed_km),
          last_performed_on: v.last_performed_on || null, notes: v.notes || null, is_active: v.is_active,
        },
      });
      toast.success('Schedule saved');
      onClose();
    } catch (e) {
      setError(isApiError(e) ? e.message : 'Failed');
    }
  };

  return (
    <Modal open onClose={onClose} locked={save.isPending} title={schedule ? 'Edit schedule' : 'New preventive schedule'} size="lg"
      description="Due when either interval is reached. Leave 'last performed' empty to start counting from today's mileage."
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={save.isPending} disabled={(!schedule && !v.vehicle_id) || (!v.interval_km && !v.interval_days)} onClick={() => void send()}>Save</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        <Select containerClassName="sm:col-span-2" label="Vehicle" required disabled={Boolean(schedule)} placeholder="Select…" value={v.vehicle_id} onChange={set('vehicle_id')} options={(vehicles.data?.data ?? []).map((x) => ({ value: x.id, label: `${x.registration_number} · ${x.name}` }))} />
        <Select label="Type" value={v.maintenance_type} onChange={set('maintenance_type')} options={MAINTENANCE_TYPES} />
        <Select label="Rule from" value={v.source} onChange={set('source')} options={[{ value: 'MANUFACTURER', label: 'Manufacturer' }, { value: 'COMPANY', label: 'Company policy' }]} />
        <Input label="Every (km)" type="number" value={v.interval_km} onChange={set('interval_km')} />
        <Input label="Every (days)" type="number" value={v.interval_days} onChange={set('interval_days')} />
        <Input label="Last performed at (km)" type="number" value={v.last_performed_km} onChange={set('last_performed_km')} />
        <Input label="Last performed on" type="date" value={v.last_performed_on} onChange={set('last_performed_on')} />
        <Textarea containerClassName="sm:col-span-2" label="Notes" rows={2} value={v.notes} onChange={set('notes')} />
        <Checkbox label="Active" checked={v.is_active} onChange={(e) => setV({ ...v, is_active: e.target.checked })} />
        {error && <p className="text-sm text-danger sm:col-span-2">{error}</p>}
      </div>
    </Modal>
  );
}

export default function SchedulesPage() {
  const [params, setParams] = useSearchParams();
  const vehicleId = params.get('vehicle_id') ?? '';
  const { data, isLoading, error } = useMaintenanceSchedules(vehicleId || undefined);
  const vehicles = useVehicles({ per_page: 100, sort: 'registration_number' });
  const canManage = usePermission('maintenance.manage');
  const del = useDeleteSchedule();
  const toast = useToast();
  const [editing, setEditing] = useState<MaintenanceScheduleItem | null | undefined>(undefined);
  const [deleting, setDeleting] = useState<MaintenanceScheduleItem | null>(null);

  return (
    <>
      <PageHeader title="Preventive schedules" description="Service intervals per vehicle. Overdue schedules open a maintenance request automatically each morning."
        actions={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New schedule</Button>} />
      <Card>
        <div className="border-b border-line px-4 py-3">
          <Select containerClassName="w-56" aria-label="Vehicle" placeholder="All vehicles" value={vehicleId} onChange={(e) => setParams(e.target.value ? { vehicle_id: e.target.value } : {})}
            options={(vehicles.data?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))} />
        </div>
        <DataTable
          columns={[
            { key: 'veh', header: 'Vehicle', cell: (s) => <span className="font-semibold">{s.vehicle?.registration_number}<span className="block text-xs font-normal text-ink-faint">{formatNumber(s.vehicle?.current_mileage)} km now</span></span> },
            { key: 'type', header: 'Type', cell: (s) => typeLabel(s.maintenance_type) },
            { key: 'int', header: 'Interval', cell: (s) => [s.interval_km && `${formatNumber(s.interval_km)} km`, s.interval_days && `${s.interval_days} days`].filter(Boolean).join(' / ') },
            { key: 'last', header: 'Last done', cell: (s) => <span>{formatDate(s.last_performed_on)}{s.last_performed_km !== null && <span className="block text-xs text-ink-faint">{formatNumber(s.last_performed_km)} km</span>}</span> },
            { key: 'next', header: 'Next due', cell: (s) => <span>{formatDate(s.next_due_on)}{s.next_due_km !== null && <span className="block text-xs text-ink-faint">{formatNumber(s.next_due_km)} km</span>}</span> },
            { key: 'left', header: 'Remaining', cell: (s) => [s.km_left !== null && `${formatNumber(s.km_left)} km`, s.days_left !== null && `${s.days_left} d`].filter(Boolean).join(' · ') || '—' },
            { key: 'state', header: 'State', cell: (s) => <DomainStatus status={s.state} tones={MAINT_TONES} /> },
            { key: 'act', header: '', cell: (s) => canManage && <div className="flex justify-end gap-1"><Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(s)}><Pencil className="h-4 w-4" /></Button><Button size="icon" variant="ghost" aria-label="Delete" onClick={() => setDeleting(s)}><Trash2 className="h-4 w-4" /></Button></div> },
          ]}
          rows={data}
          rowKey={(s) => s.id}
          loading={isLoading}
          error={error}
          empty={<EmptyState icon={<CalendarClock className="h-5 w-5" />} title="No preventive schedules" description="Add service intervals so FleetFlow can remind you before work is due." />}
        />
      </Card>
      {editing !== undefined && <ScheduleForm schedule={editing} onClose={() => setEditing(undefined)} />}
      <ConfirmDialog open={deleting !== null} onClose={() => setDeleting(null)} tone="danger" loading={del.isPending} title="Delete this schedule?" description="Past maintenance records are kept." confirmLabel="Delete"
        onConfirm={async () => { if (!deleting) return; try { await del.mutateAsync(deleting.id); toast.success('Schedule deleted'); setDeleting(null); } catch (e) { toast.apiError(e); } }} />
    </>
  );
}
