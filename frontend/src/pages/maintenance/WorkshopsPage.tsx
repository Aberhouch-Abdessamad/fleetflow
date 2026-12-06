import { useState } from 'react';
import { Building, Pencil, Plus } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useSaveWorkshop, useWorkshops } from '@/api/maintenance';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Checkbox, Input, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import type { Workshop } from '@/types/models';

function WorkshopForm({ workshop, onClose }: { workshop: Workshop | null; onClose: () => void }) {
  const save = useSaveWorkshop();
  const toast = useToast();
  const [v, setV] = useState({ name: workshop?.name ?? '', is_internal: workshop?.is_internal ?? false, contact_name: workshop?.contact_name ?? '', phone: workshop?.phone ?? '', email: workshop?.email ?? '', address: workshop?.address ?? '', notes: workshop?.notes ?? '', is_active: workshop?.is_active ?? true });
  const [error, setError] = useState<string>();
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) => setV({ ...v, [k]: e.target.value });
  const send = async () => {
    try {
      await save.mutateAsync({ ...(workshop ? { id: workshop.id } : {}), input: { ...v, contact_name: v.contact_name || null, phone: v.phone || null, email: v.email || null, address: v.address || null, notes: v.notes || null } });
      toast.success('Workshop saved');
      onClose();
    } catch (e) {
      setError(isApiError(e) ? e.message : 'Failed');
    }
  };
  return (
    <Modal open onClose={onClose} locked={save.isPending} title={workshop ? `Edit ${workshop.name}` : 'New workshop'} size="lg"
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={save.isPending} disabled={!v.name.trim()} onClick={() => void send()}>Save</Button></>}>
      <div className="grid gap-4 sm:grid-cols-2">
        <Input containerClassName="sm:col-span-2" label="Name" required value={v.name} onChange={set('name')} />
        <Input label="Contact person" value={v.contact_name} onChange={set('contact_name')} />
        <Input label="Phone" value={v.phone} onChange={set('phone')} />
        <Input label="Email" type="email" value={v.email} onChange={set('email')} />
        <Input label="Address" value={v.address} onChange={set('address')} />
        <Textarea containerClassName="sm:col-span-2" label="Notes" rows={2} value={v.notes} onChange={set('notes')} />
        <Checkbox label="Internal workshop (own garage)" checked={v.is_internal} onChange={(e) => setV({ ...v, is_internal: e.target.checked })} />
        <Checkbox label="Active" checked={v.is_active} onChange={(e) => setV({ ...v, is_active: e.target.checked })} />
        {error && <p className="text-sm text-danger sm:col-span-2">{error}</p>}
      </div>
    </Modal>
  );
}

export default function WorkshopsPage() {
  const { data, isLoading, error } = useWorkshops(true);
  const canManage = usePermission('maintenance.manage');
  const [editing, setEditing] = useState<Workshop | null | undefined>(undefined);

  return (
    <>
      <PageHeader title="Workshops" description="Garages and service partners used for maintenance."
        actions={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New workshop</Button>} />
      <Card>
        <DataTable
          columns={[
            { key: 'n', header: 'Workshop', cell: (w) => <div className="flex items-center gap-2"><span className="font-semibold">{w.name}</span>{w.is_internal && <Badge tone="brand">Internal</Badge>}{!w.is_active && <Badge>Inactive</Badge>}</div> },
            { key: 'c', header: 'Contact', cell: (w) => <span>{w.contact_name ?? '—'}{w.phone && <span className="block text-xs text-ink-faint">{w.phone}</span>}</span> },
            { key: 'e', header: 'Email', cell: (w) => w.email ?? '—' },
            { key: 'a', header: 'Address', cell: (w) => <span className="line-clamp-1 max-w-xs">{w.address ?? '—'}</span> },
            { key: 'o', header: 'Open jobs', cell: (w) => w.open_requests_count ?? 0 },
            { key: 'x', header: '', cell: (w) => canManage && <Button size="icon" variant="ghost" aria-label={`Edit ${w.name}`} onClick={() => setEditing(w)}><Pencil className="h-4 w-4" /></Button> },
          ]}
          rows={data}
          rowKey={(w) => w.id}
          loading={isLoading}
          error={error}
          empty={<EmptyState icon={<Building className="h-5 w-5" />} title="No workshops yet" />}
        />
      </Card>
      {editing !== undefined && <WorkshopForm workshop={editing} onClose={() => setEditing(undefined)} />}
    </>
  );
}
