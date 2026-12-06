import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useVehicleCategoryOptions, vehicleCategories } from '@/api/resources';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { applyApiErrors } from '@/lib/forms';
import { useListState } from '@/lib/useListState';
import { humanize } from '@/lib/utils';
import type { VehicleCategory } from '@/types/models';

const schema = z.object({
  name: z.string().trim().min(1, 'Enter a name').max(100),
  type: z.string().min(1, 'Select a base type'),
  license_category: z.string(),
  description: z.string().trim().max(500),
  is_active: z.boolean(),
});
type FormValues = z.infer<typeof schema>;

function CategoryForm({ category, onClose }: { category: VehicleCategory | null; onClose: () => void }) {
  const save = vehicleCategories.useSave();
  const options = useVehicleCategoryOptions();
  const toast = useToast();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: category?.name ?? '',
      type: category?.type ?? '',
      license_category: category?.license_category ?? '',
      description: category?.description ?? '',
      is_active: category?.is_active ?? true,
    },
  });

  const onSubmit = handleSubmit(async (v) => {
    try {
      await save.mutateAsync({
        ...(category ? { id: category.id } : {}),
        input: { ...v, license_category: v.license_category || null, description: v.description || null },
      });
      toast.success(category ? 'Category updated' : 'Category created');
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  return (
    <Modal
      open
      onClose={onClose}
      locked={save.isPending}
      title={category ? `Edit ${category.name}` : 'New vehicle category'}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>Cancel</Button>
          <Button type="submit" form="category-form" loading={save.isPending}>{category ? 'Save changes' : 'Create category'}</Button>
        </>
      }
    >
      <form id="category-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input containerClassName="sm:col-span-2" label="Name" required error={errors.name?.message} {...register('name')} />
        <Select
          label="Base type"
          required
          placeholder="Select…"
          options={(options.data?.types ?? []).map((t) => ({ value: t, label: humanize(t.toLowerCase()) }))}
          error={errors.type?.message}
          {...register('type')}
        />
        <Select
          label="Required licence"
          hint="Minimum driving licence category for drivers of this category."
          placeholder="Not specified"
          options={(options.data?.license_categories ?? []).map((l) => ({ value: l, label: l }))}
          error={errors.license_category?.message}
          {...register('license_category')}
        />
        <div className="sm:col-span-2">
          <Textarea label="Description" error={errors.description?.message} {...register('description')} />
        </div>
        <Checkbox label="Active" description="Inactive categories can't be selected for new vehicles." {...register('is_active')} />
      </form>
    </Modal>
  );
}

export default function VehicleCategoriesPage() {
  const canManage = usePermission('vehicle_categories.manage');
  const list = useListState({ sort: 'name' });
  const query = vehicleCategories.useList(list.params);
  const remove = vehicleCategories.useRemove();
  const toast = useToast();
  const [editing, setEditing] = useState<VehicleCategory | null | undefined>(undefined);
  const [deleting, setDeleting] = useState<VehicleCategory | null>(null);
  const [deleteError, setDeleteError] = useState<string>();

  useEffect(() => setDeleteError(undefined), [deleting]);

  const columns: Column<VehicleCategory>[] = [
    { key: 'name', header: 'Category', sortKey: 'name', cell: (c) => <span className="font-semibold">{c.name}</span> },
    { key: 'type', header: 'Base type', sortKey: 'type', cell: (c) => <Badge tone="brand">{humanize(c.type.toLowerCase())}</Badge> },
    { key: 'license', header: 'Licence', cell: (c) => c.license_category ?? <span className="text-ink-faint">—</span> },
    { key: 'description', header: 'Description', cell: (c) => <span className="line-clamp-1 max-w-sm text-ink-muted">{c.description ?? '—'}</span> },
    { key: 'status', header: 'Status', cell: (c) => <Badge tone={c.is_active ? 'success' : 'neutral'} dot>{c.is_active ? 'Active' : 'Inactive'}</Badge> },
    ...(canManage
      ? [{
          key: 'actions',
          header: <span className="sr-only">Actions</span>,
          className: 'text-right',
          cell: (c: VehicleCategory) => (
            <div className="flex justify-end gap-1">
              <Button variant="ghost" size="icon" aria-label={`Edit ${c.name}`} onClick={() => setEditing(c)}><Pencil className="h-4 w-4" /></Button>
              <Button variant="ghost" size="icon" aria-label={`Delete ${c.name}`} onClick={() => setDeleting(c)}><Trash2 className="h-4 w-4" /></Button>
            </div>
          ),
        }]
      : []),
  ];

  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
        <p className="text-sm text-ink-muted">Categories classify vehicles and set the minimum licence drivers need.</p>
        {canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New category</Button>}
      </div>
      <DataTable
        columns={columns}
        rows={query.data?.data}
        rowKey={(c) => c.id}
        loading={query.isLoading}
        fetching={query.isFetching}
        error={query.error}
        onRetry={() => void query.refetch()}
        sort={String(list.params.sort ?? '')}
        onSortChange={list.setSort}
        meta={query.data?.meta}
        onPageChange={list.setPage}
        empty={<EmptyState icon={<Tags className="h-5 w-5" />} title="No vehicle categories" />}
      />

      {editing !== undefined && <CategoryForm category={editing} onClose={() => setEditing(undefined)} />}

      <ConfirmDialog
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        title={`Delete ${deleting?.name ?? 'category'}?`}
        description="Categories used by vehicles can't be deleted. Deactivate them instead."
        confirmLabel="Delete category"
        tone="danger"
        loading={remove.isPending}
        error={deleteError}
        onConfirm={async () => {
          if (!deleting) return;
          try {
            await remove.mutateAsync(deleting.id);
            toast.success('Category deleted');
            setDeleting(null);
          } catch (e) {
            setDeleteError(isApiError(e) ? e.message : 'Delete failed');
          }
        }}
      />
    </Card>
  );
}
