import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { Ban, Check, CheckCircle2, Pencil, Play, Plus, Trash2, X } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useMaintenanceAction, useMaintenanceRequest, useWorkshops } from '@/api/maintenance';
import { FileLink } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input, Select, Textarea } from '@/components/ui/Form';
import { DetailRow } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDate, formatDateTime, formatMoney, formatNumber, humanize } from '@/lib/utils';
import type { MaintenanceRequestItem } from '@/types/models';
import { MAINT_TONES, PRIORITIES, typeLabel } from './shared';

type Part = { name: string; part_number: string; quantity: string; unit_cost: string };

function PlanModal({ req, approve, onClose }: { req: MaintenanceRequestItem; approve: boolean; onClose: () => void }) {
  const action = useMaintenanceAction(req.id);
  const workshops = useWorkshops();
  const toast = useToast();
  const [v, setV] = useState({ workshop_id: req.workshop?.id.toString() ?? '', assigned_mechanic: req.assigned_mechanic ?? '', scheduled_date: req.scheduled_date ?? '', priority: req.priority, description: req.description });
  const [error, setError] = useState<string>();
  const send = async () => {
    const input = { workshop_id: v.workshop_id ? Number(v.workshop_id) : null, assigned_mechanic: v.assigned_mechanic || null, scheduled_date: v.scheduled_date || null };
    try {
      await action.mutateAsync(approve ? { action: 'approve', input } : { action: 'update', input: { ...input, priority: v.priority, description: v.description } });
      toast.success(approve ? 'Request approved' : 'Saved');
      onClose();
    } catch (e) {
      setError(isApiError(e) ? e.message : 'Failed');
    }
  };
  return (
    <Modal open onClose={onClose} locked={action.isPending} title={approve ? `Approve ${req.reference}` : `Edit ${req.reference}`} size="lg"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={action.isPending} onClick={() => void send()}>{approve ? 'Approve' : 'Save'}</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        <Select label="Workshop" placeholder="Not decided" value={v.workshop_id} onChange={(e) => setV({ ...v, workshop_id: e.target.value })} options={(workshops.data ?? []).map((w) => ({ value: w.id, label: w.name }))} />
        <Input label="Mechanic" value={v.assigned_mechanic} onChange={(e) => setV({ ...v, assigned_mechanic: e.target.value })} />
        <Input label="Planned date" type="date" value={v.scheduled_date} onChange={(e) => setV({ ...v, scheduled_date: e.target.value })} />
        {!approve && <Select label="Priority" value={v.priority} onChange={(e) => setV({ ...v, priority: e.target.value as typeof v.priority })} options={PRIORITIES} />}
        {!approve && <Textarea containerClassName="sm:col-span-2" label="Description" rows={3} value={v.description} onChange={(e) => setV({ ...v, description: e.target.value })} />}
        {error && <p className="text-sm text-danger sm:col-span-2">{error}</p>}
      </div>
    </Modal>
  );
}

function CompleteModal({ req, onClose }: { req: MaintenanceRequestItem; onClose: () => void }) {
  const action = useMaintenanceAction(req.id);
  const workshops = useWorkshops();
  const toast = useToast();
  const [v, setV] = useState({ performed_on: new Date().toISOString().slice(0, 10), odometer: req.vehicle?.current_mileage.toString() ?? '', labor_cost: '', mechanic: req.assigned_mechanic ?? '', workshop_id: req.workshop?.id.toString() ?? '', invoice_number: '', notes: '' });
  const [parts, setParts] = useState<Part[]>([]);
  const [invoices, setInvoices] = useState<File[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string>();
  const partsTotal = parts.reduce((s, p) => s + (Number(p.quantity) || 0) * (Number(p.unit_cost) || 0), 0);
  const total = partsTotal + (Number(v.labor_cost) || 0);
  const setPart = (i: number, patch: Partial<Part>) => setParts((all) => all.map((p, n) => (n === i ? { ...p, ...patch } : p)));

  const send = async () => {
    setErrors({});
    setError(undefined);
    const form = new FormData();
    Object.entries(v).forEach(([k, val]) => { if (val !== '') form.append(k, val); });
    parts.filter((p) => p.name.trim()).forEach((p, i) => {
      form.append(`parts[${i}][name]`, p.name);
      if (p.part_number) form.append(`parts[${i}][part_number]`, p.part_number);
      form.append(`parts[${i}][quantity]`, p.quantity || '1');
      form.append(`parts[${i}][unit_cost]`, p.unit_cost || '0');
    });
    invoices.forEach((f) => form.append('invoices[]', f));
    try {
      await action.mutateAsync({ action: 'complete', form });
      toast.success('Maintenance completed');
      onClose();
    } catch (e) {
      if (isApiError(e)) {
        setError(e.message);
        setErrors(Object.fromEntries(Object.entries(e.errors ?? {}).map(([k, m]) => [k, m[0] ?? ''])));
      } else setError('Failed');
    }
  };

  return (
    <Modal open onClose={onClose} locked={action.isPending} title={`Complete ${req.reference}`} size="lg"
      description="Records the work, updates mileage and preventive schedules, resolves linked defects and sends the cost to accounting for approval."
      footer={<><span className="mr-auto text-sm text-ink-muted">Total: <span className="font-semibold text-ink">{formatNumber(total, 2)}</span></span><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={action.isPending} disabled={!v.odometer} onClick={() => void send()}>Complete</Button></>}>
      <div className="space-y-5">
        <div className="grid gap-4 sm:grid-cols-3">
          <Input label="Performed on" type="date" value={v.performed_on} onChange={(e) => setV({ ...v, performed_on: e.target.value })} error={errors.performed_on} />
          <Input label="Odometer (km)" type="number" required value={v.odometer} onChange={(e) => setV({ ...v, odometer: e.target.value })} error={errors.odometer} hint={req.vehicle ? `Last recorded ${formatNumber(req.vehicle.current_mileage)} km` : undefined} />
          <Input label="Labour cost" type="number" step="0.01" value={v.labor_cost} onChange={(e) => setV({ ...v, labor_cost: e.target.value })} error={errors.labor_cost} />
          <Select label="Workshop" placeholder="None" value={v.workshop_id} onChange={(e) => setV({ ...v, workshop_id: e.target.value })} options={(workshops.data ?? []).map((w) => ({ value: w.id, label: w.name }))} />
          <Input label="Mechanic" value={v.mechanic} onChange={(e) => setV({ ...v, mechanic: e.target.value })} />
          <Input label="Invoice number" value={v.invoice_number} onChange={(e) => setV({ ...v, invoice_number: e.target.value })} />
        </div>
        <div>
          <div className="mb-2 flex items-center justify-between"><h3 className="text-sm font-semibold">Parts</h3><Button size="sm" variant="secondary" icon={<Plus className="h-4 w-4" />} onClick={() => setParts((p) => [...p, { name: '', part_number: '', quantity: '1', unit_cost: '' }])}>Add part</Button></div>
          {parts.length === 0 ? <p className="text-sm text-ink-faint">No parts used.</p> : (
            <ul className="space-y-2">
              {parts.map((p, i) => (
                <li key={i} className="grid grid-cols-[1fr_120px_80px_110px_auto] items-end gap-2">
                  <Input aria-label="Part name" placeholder="Part" value={p.name} onChange={(e) => setPart(i, { name: e.target.value })} error={errors[`parts.${i}.name`]} />
                  <Input aria-label="Part number" placeholder="Part no." value={p.part_number} onChange={(e) => setPart(i, { part_number: e.target.value })} />
                  <Input aria-label="Quantity" type="number" step="0.01" value={p.quantity} onChange={(e) => setPart(i, { quantity: e.target.value })} />
                  <Input aria-label="Unit cost" type="number" step="0.01" placeholder="Unit cost" value={p.unit_cost} onChange={(e) => setPart(i, { unit_cost: e.target.value })} />
                  <Button variant="ghost" size="icon" aria-label="Remove part" onClick={() => setParts((all) => all.filter((_, n) => n !== i))}><Trash2 className="h-4 w-4" /></Button>
                </li>
              ))}
            </ul>
          )}
        </div>
        <Textarea label="Work notes" rows={2} value={v.notes} onChange={(e) => setV({ ...v, notes: e.target.value })} />
        <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-line px-3 py-2 text-sm font-medium hover:bg-surface-muted">
          <Plus className="h-4 w-4" /> {invoices.length ? `${invoices.length} invoice file(s)` : 'Attach invoice'}
          <input type="file" accept="application/pdf,image/*" multiple className="sr-only" onChange={(e) => setInvoices(Array.from(e.target.files ?? []).slice(0, 5))} />
        </label>
        {error && <p className="text-sm text-danger">{error}</p>}
      </div>
    </Modal>
  );
}

export default function RequestDetailPage() {
  const id = Number(useParams().id);
  const { data: r, error, isLoading, refetch } = useMaintenanceRequest(id);
  const canManage = usePermission('maintenance.manage');
  const action = useMaintenanceAction(id);
  const toast = useToast();
  const [dialog, setDialog] = useState<'approve' | 'edit' | 'reject' | 'cancel' | 'start' | 'complete' | null>(null);
  const [err, setErr] = useState<string>();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !r) return <Card><CardSkeleton lines={8} /></Card>;
  const rec = r.record;

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Requests', to: '/maintenance/requests' }, { label: r.reference }]}
        title={<span className="flex flex-wrap items-center gap-3">{r.reference} <DomainStatus status={r.status} tones={MAINT_TONES} /> <DomainStatus status={r.priority} tones={MAINT_TONES} /></span>}
        description={`${typeLabel(r.maintenance_type)} · ${r.vehicle?.registration_number ?? ''}`}
        actions={canManage && <>
          {['REQUESTED', 'APPROVED', 'IN_PROGRESS'].includes(r.status) && <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setDialog('edit')}>Edit</Button>}
          {['REQUESTED', 'APPROVED'].includes(r.status) && <Button variant="ghost" icon={<Ban className="h-4 w-4" />} onClick={() => setDialog('cancel')}>Cancel</Button>}
          {r.status === 'REQUESTED' && <>
            <Button variant="danger-soft" icon={<X className="h-4 w-4" />} onClick={() => setDialog('reject')}>Reject</Button>
            <Button icon={<Check className="h-4 w-4" />} onClick={() => setDialog('approve')}>Approve</Button>
          </>}
          {r.status === 'APPROVED' && <Button icon={<Play className="h-4 w-4" />} onClick={() => setDialog('start')}>Start work</Button>}
          {r.status === 'IN_PROGRESS' && <Button icon={<CheckCircle2 className="h-4 w-4" />} onClick={() => setDialog('complete')}>Complete</Button>}
        </>} />

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <Card><CardHeader title="Work requested" /><CardBody><p className="whitespace-pre-line text-sm">{r.description}</p>
            {r.rejection_reason && <p className="mt-3 text-sm"><span className="font-semibold text-danger">{r.status === 'CANCELLED' ? 'Cancelled' : 'Rejected'}:</span> {r.rejection_reason}</p>}
          </CardBody></Card>

          {((r.issues?.length ?? 0) > 0 || (r.incidents?.length ?? 0) > 0) && (
            <Card>
              <CardHeader title="Linked defects" description="Resolved automatically when this work is completed." />
              <ul className="divide-y divide-line">
                {r.issues?.map((i) => <li key={`i${i.id}`} className="flex items-center gap-3 px-5 py-3 text-sm"><Link className="flex-1 hover:underline" to={`/app/inspections/${i.inspection_id}`}>{i.title}</Link><DomainStatus status={i.severity} tones={{ CRITICAL: 'danger', MINOR: 'warning' }} /><DomainStatus status={i.status} tones={{ OPEN: 'warning', RESOLVED: 'success' }} /></li>)}
                {r.incidents?.map((i) => <li key={`n${i.id}`} className="flex items-center gap-3 px-5 py-3 text-sm"><Link className="flex-1 hover:underline" to={`/app/incidents/${i.id}`}>{i.reference} · {humanize(i.type.toLowerCase())}</Link><DomainStatus status={i.status} tones={{ OPEN: 'danger', ACKNOWLEDGED: 'warning', RESOLVED: 'success' }} /></li>)}
              </ul>
            </Card>
          )}

          {rec && (
            <Card>
              <CardHeader title="Work performed" description={`${formatDate(rec.performed_on)} · ${formatNumber(rec.odometer)} km`} />
              <CardBody className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-3">
                  <div><div className="text-xs text-ink-faint">Labour</div><div className="text-lg font-semibold">{formatMoney(rec.labor_cost, rec.currency)}</div></div>
                  <div><div className="text-xs text-ink-faint">Parts</div><div className="text-lg font-semibold">{formatMoney(rec.parts_cost, rec.currency)}</div></div>
                  <div><div className="text-xs text-ink-faint">Total</div><div className="text-lg font-semibold">{formatMoney(rec.total_cost, rec.currency)}</div></div>
                </div>
                {(rec.parts?.length ?? 0) > 0 && (
                  <table className="w-full text-sm"><thead><tr className="text-left text-xs text-ink-faint"><th className="py-1">Part</th><th>No.</th><th className="text-right">Qty</th><th className="text-right">Unit</th><th className="text-right">Total</th></tr></thead>
                    <tbody className="divide-y divide-line">{rec.parts!.map((p) => <tr key={p.id}><td className="py-1.5">{p.name}</td><td className="text-ink-muted">{p.part_number ?? '—'}</td><td className="text-right">{p.quantity}</td><td className="text-right">{formatMoney(p.unit_cost, rec.currency)}</td><td className="text-right font-semibold">{formatMoney(p.total_cost, rec.currency)}</td></tr>)}</tbody></table>
                )}
                {rec.notes && <p className="text-sm text-ink-muted">{rec.notes}</p>}
                <div className="flex flex-wrap gap-3 text-sm">
                  {rec.invoices?.map((f) => <FileLink key={f.id} url={f.url} className="font-semibold text-accent hover:underline">{f.name}</FileLink>)}
                  {rec.expenses?.map((e) => <Link key={e.id} to={`/app/expenses/${e.id}`} className="text-accent hover:underline">Expense {e.reference} ({e.status.toLowerCase()})</Link>)}
                </div>
              </CardBody>
            </Card>
          )}
        </div>
        <Card className="h-fit">
          <CardHeader title="Details" />
          <CardBody className="py-1"><dl className="divide-y divide-line">
            <DetailRow label="Vehicle">{r.vehicle ? <Link className="font-semibold hover:underline" to={`/app/vehicles/${r.vehicle.id}`}>{r.vehicle.registration_number}</Link> : '—'}{r.vehicle && <span className="block text-xs text-ink-muted">{humanize(r.vehicle.status.toLowerCase())} · {formatNumber(r.vehicle.current_mileage)} km</span>}</DetailRow>
            <DetailRow label="Source">{humanize(r.source.toLowerCase())}</DetailRow>
            <DetailRow label="Requested by">{r.requested_by?.name ?? 'System'} · {formatDateTime(r.created_at)}</DetailRow>
            <DetailRow label="Workshop">{r.workshop?.name ?? '—'}</DetailRow>
            <DetailRow label="Mechanic">{r.assigned_mechanic ?? '—'}</DetailRow>
            <DetailRow label="Planned date">{formatDate(r.scheduled_date)}</DetailRow>
            {r.reviewed_by && <DetailRow label="Reviewed by">{r.reviewed_by.name} · {formatDateTime(r.reviewed_at)}</DetailRow>}
            {r.started_at && <DetailRow label="Started">{formatDateTime(r.started_at)}</DetailRow>}
            {r.completed_at && <DetailRow label="Completed">{formatDateTime(r.completed_at)}</DetailRow>}
          </dl></CardBody>
        </Card>
      </div>

      {(dialog === 'approve' || dialog === 'edit') && <PlanModal req={r} approve={dialog === 'approve'} onClose={() => setDialog(null)} />}
      {dialog === 'complete' && <CompleteModal req={r} onClose={() => setDialog(null)} />}
      {(dialog === 'reject' || dialog === 'cancel') && (
        <ConfirmDialog open onClose={() => { setDialog(null); setErr(undefined); }} tone="danger" loading={action.isPending} error={err}
          title={dialog === 'reject' ? `Reject ${r.reference}?` : `Cancel ${r.reference}?`} description="The requester can see the reason." confirmLabel={dialog === 'reject' ? 'Reject' : 'Cancel request'}
          reason={{ label: 'Reason', minLength: 3 }}
          onConfirm={async (reason) => {
            try { await action.mutateAsync({ action: dialog, reason }); toast.success('Saved'); setDialog(null); } catch (e) { setErr(isApiError(e) ? e.message : 'Failed'); }
          }} />
      )}
      {dialog === 'start' && (
        <ConfirmDialog open onClose={() => { setDialog(null); setErr(undefined); }} loading={action.isPending} error={err}
          title={`Start work on ${r.vehicle?.registration_number}?`} description="The vehicle is set to Maintenance and cannot be assigned to trips until the work is completed." confirmLabel="Start work"
          onConfirm={async () => {
            try { await action.mutateAsync({ action: 'start' }); toast.success('Work started'); setDialog(null); } catch (e) { setErr(isApiError(e) ? e.message : 'Failed'); }
          }} />
      )}
    </>
  );
}
