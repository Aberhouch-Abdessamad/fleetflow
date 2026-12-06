import { useState } from 'react';
import { ArrowDown, ArrowUp, Pencil, Plus, ShieldAlert, Trash2 } from 'lucide-react';
import { useInspectionTemplates, useSaveTemplate } from '@/api/execution';
import { useFleetOptions } from '@/api/fleet';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { Checkbox, Input, Select } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { humanize } from '@/lib/utils';
import type { InspectionTemplate, InspectionType } from '@/types/models';

type Item = { label: string; is_critical: boolean; requires_photo_on_fail: boolean };

function TemplateEditor({ template, onClose }: { template: InspectionTemplate | null; onClose: () => void }) {
  const save = useSaveTemplate();
  const options = useFleetOptions();
  const toast = useToast();
  const [name, setName] = useState(template?.name ?? '');
  const [type, setType] = useState<InspectionType>(template?.type ?? 'PRE_TRIP');
  const [categoryId, setCategoryId] = useState(template?.vehicle_category?.id.toString() ?? '');
  const [active, setActive] = useState(template?.is_active ?? true);
  const [items, setItems] = useState<Item[]>(template?.items?.map((i) => ({ label: i.label, is_critical: i.is_critical, requires_photo_on_fail: i.requires_photo_on_fail })) ?? [{ label: '', is_critical: false, requires_photo_on_fail: false }]);
  const [error, setError] = useState<string>();

  const update = (i: number, patch: Partial<Item>) => setItems((all) => all.map((x, n) => (n === i ? { ...x, ...patch } : x)));
  const move = (i: number, d: -1 | 1) => setItems((all) => {
    const next = [...all];
    const t = i + d;
    if (t < 0 || t >= next.length) return all;
    [next[i], next[t]] = [next[t] as Item, next[i] as Item];
    return next;
  });

  const submit = async () => {
    setError(undefined);
    try {
      await save.mutateAsync({ ...(template ? { id: template.id } : {}), input: { name, type, vehicle_category_id: categoryId ? Number(categoryId) : null, is_active: active, items: items.filter((i) => i.label.trim()) } });
      toast.success('Checklist saved');
      onClose();
    } catch (e) {
      setError(isApiError(e) ? e.message : 'Save failed');
    }
  };

  return (
    <Modal open onClose={onClose} locked={save.isPending} size="lg" title={template ? `Edit ${template.name}` : 'New checklist'}
      description="Past inspections keep their own answers; changes apply to new inspections."
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button loading={save.isPending} disabled={!name.trim() || !items.some((i) => i.label.trim())} onClick={() => void submit()}>Save checklist</Button></>}>
      <div className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-3">
          <Input label="Name" required value={name} onChange={(e) => setName(e.target.value)} />
          <Select label="Type" value={type} onChange={(e) => setType(e.target.value as InspectionType)} options={['PRE_TRIP', 'POST_TRIP', 'ROUTINE'].map((t) => ({ value: t, label: humanize(t.toLowerCase()) }))} />
          <Select label="Vehicle category" placeholder="All categories" value={categoryId} onChange={(e) => setCategoryId(e.target.value)} options={(options.data?.vehicle_categories ?? []).map((c) => ({ value: c.id, label: c.name }))} />
        </div>
        <Checkbox label="Active" checked={active} onChange={(e) => setActive(e.target.checked)} />
        <ul className="space-y-2">
          {items.map((item, i) => (
            <li key={i} className="flex flex-wrap items-center gap-2 rounded-xl border border-line p-2">
              <Input containerClassName="min-w-[200px] flex-1" aria-label={`Item ${i + 1}`} placeholder="Check item" value={item.label} onChange={(e) => update(i, { label: e.target.value })} />
              <Checkbox label="Critical" checked={item.is_critical} onChange={(e) => update(i, { is_critical: e.target.checked, requires_photo_on_fail: e.target.checked || item.requires_photo_on_fail })} />
              <Checkbox label="Photo on fail" checked={item.requires_photo_on_fail} onChange={(e) => update(i, { requires_photo_on_fail: e.target.checked })} />
              <Button variant="ghost" size="icon" aria-label="Move up" onClick={() => move(i, -1)}><ArrowUp className="h-4 w-4" /></Button>
              <Button variant="ghost" size="icon" aria-label="Move down" onClick={() => move(i, 1)}><ArrowDown className="h-4 w-4" /></Button>
              <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setItems((all) => all.filter((_, n) => n !== i))}><Trash2 className="h-4 w-4" /></Button>
            </li>
          ))}
        </ul>
        <Button variant="secondary" size="sm" icon={<Plus className="h-4 w-4" />} onClick={() => setItems((all) => [...all, { label: '', is_critical: false, requires_photo_on_fail: false }])}>Add item</Button>
        {error && <p className="text-sm text-danger">{error}</p>}
      </div>
    </Modal>
  );
}

export function InspectionTemplatesPanel({ canManage }: { canManage: boolean }) {
  const { data, isLoading } = useInspectionTemplates();
  const [editing, setEditing] = useState<InspectionTemplate | null | undefined>(undefined);

  return (
    <Card>
      <CardHeader title="Inspection checklists" description="A category-specific checklist takes precedence over a general one."
        actions={canManage && <Button size="sm" icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New checklist</Button>} />
      {isLoading ? <CardSkeleton /> : !data?.length ? <EmptyState title="No checklists" /> : (
        <ul className="divide-y divide-line">
          {data.map((t) => (
            <li key={t.id} className="px-5 py-4">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">{t.name}</span>
                <Badge tone="brand">{humanize(t.type.toLowerCase())}</Badge>
                <Badge>{t.vehicle_category?.name ?? 'All categories'}</Badge>
                {!t.is_active && <Badge tone="neutral">Inactive</Badge>}
                {canManage && <Button className="ml-auto" variant="ghost" size="sm" icon={<Pencil className="h-4 w-4" />} onClick={() => setEditing(t)}>Edit</Button>}
              </div>
              <div className="mt-2 flex flex-wrap gap-1.5">
                {t.items?.map((i) => <span key={i.id} className="inline-flex items-center gap-1 rounded-lg bg-surface-sunken px-2 py-0.5 text-xs">{i.is_critical && <ShieldAlert className="h-3 w-3 text-danger" />}{i.label}</span>)}
              </div>
            </li>
          ))}
        </ul>
      )}
      {editing !== undefined && <TemplateEditor template={editing} onClose={() => setEditing(undefined)} />}
    </Card>
  );
}
