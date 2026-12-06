import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { GitBranch, Pencil, Plus, Trash2 } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { branches, departments } from '@/api/resources';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/Form';
import { SearchInput } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { applyApiErrors } from '@/lib/forms';
import { useListState } from '@/lib/useListState';
import type { Department } from '@/types/models';

const schema = z.object({
  name: z.string().trim().min(1, 'Enter a department name').max(150),
  code: z.string().trim().min(1, 'Enter a short code').max(30).regex(/^[A-Za-z0-9_-]+$/, 'Letters, numbers, dashes and underscores only'),
  branch_id: z.string(),
  description: z.string().trim().max(500),
  is_active: z.boolean(),
});
type FormValues = z.infer<typeof schema>;

function useBranchOptions() {
  const q = branches.useList({ per_page: 100, sort: 'name' });
  return (q.data?.data ?? []).map((b) => ({ value: b.id, label: b.name }));
}

function DepartmentForm({ department, onClose }: { department: Department | null; onClose: () => void }) {
  const save = departments.useSave();
  const toast = useToast();
  const branchOptions = useBranchOptions();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: department?.name ?? '',
      code: department?.code ?? '',
      branch_id: department?.branch?.id.toString() ?? '',
      description: department?.description ?? '',
      is_active: department?.is_active ?? true,
    },
  });

  const onSubmit = handleSubmit(async (v) => {
    try {
      await save.mutateAsync({
        ...(department ? { id: department.id } : {}),
        input: { ...v, branch_id: v.branch_id ? Number(v.branch_id) : null, description: v.description || null },
      });
      toast.success(department ? 'Department updated' : 'Department created');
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
      title={department ? `Edit ${department.name}` : 'New department'}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>Cancel</Button>
          <Button type="submit" form="department-form" loading={save.isPending}>{department ? 'Save changes' : 'Create department'}</Button>
        </>
      }
    >
      <form id="department-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Name" required error={errors.name?.message} {...register('name')} />
        <Input label="Code" required className="uppercase" error={errors.code?.message} {...register('code')} />
        <Select containerClassName="sm:col-span-2" label="Branch" placeholder="Company-wide" options={branchOptions} error={errors.branch_id?.message} {...register('branch_id')} />
        <Textarea label="Description" error={errors.description?.message} {...register('description')} className="sm:col-span-2" />
        <Checkbox label="Active" {...register('is_active')} />
      </form>
    </Modal>
  );
}

export default function DepartmentsPage() {
  const canManage = usePermission('departments.manage');
  const list = useListState({ sort: 'name', filters: ['branch_id'] });
  const query = departments.useList(list.params);
  const branchOptions = useBranchOptions();
  const remove = departments.useRemove();
  const toast = useToast();
  const [editing, setEditing] = useState<Department | null | undefined>(undefined);
  const [deleting, setDeleting] = useState<Department | null>(null);
  const [deleteError, setDeleteError] = useState<string>();

  useEffect(() => setDeleteError(undefined), [deleting]);

  const columns: Column<Department>[] = [
    {
      key: 'name',
      header: 'Department',
      sortKey: 'name',
      cell: (d) => (
        <div>
          <div className="font-semibold">{d.name}</div>
          {d.description && <div className="max-w-md truncate text-xs text-ink-faint">{d.description}</div>}
        </div>
      ),
    },
    { key: 'code', header: 'Code', sortKey: 'code', cell: (d) => <code className="rounded bg-surface-sunken px-1.5 py-0.5 text-xs font-semibold">{d.code}</code> },
    { key: 'branch', header: 'Branch', cell: (d) => d.branch?.name ?? <span className="text-ink-faint">Company-wide</span> },
    { key: 'users', header: 'Users', cell: (d) => <span className="tabular">{d.users_count ?? 0}</span> },
    { key: 'status', header: 'Status', cell: (d) => <Badge tone={d.is_active ? 'success' : 'neutral'} dot>{d.is_active ? 'Active' : 'Inactive'}</Badge> },
    ...(canManage
      ? [{
          key: 'actions',
          header: <span className="sr-only">Actions</span>,
          className: 'text-right',
          cell: (d: Department) => (
            <div className="flex justify-end gap-1">
              <Button variant="ghost" size="icon" aria-label={`Edit ${d.name}`} onClick={() => setEditing(d)}><Pencil className="h-4 w-4" /></Button>
              <Button variant="ghost" size="icon" aria-label={`Delete ${d.name}`} onClick={() => setDeleting(d)}><Trash2 className="h-4 w-4" /></Button>
            </div>
          ),
        }]
      : []),
  ];

  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
        <div className="flex flex-wrap items-center gap-3">
          <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Search departments…" />
          <Select
            containerClassName="w-48"
            aria-label="Filter by branch"
            placeholder="All branches"
            options={branchOptions}
            value={String(list.params.branch_id ?? '')}
            onChange={(e) => list.setFilter('branch_id', e.target.value)}
          />
        </div>
        {canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New department</Button>}
      </div>
      <DataTable
        columns={columns}
        rows={query.data?.data}
        rowKey={(d) => d.id}
        loading={query.isLoading}
        fetching={query.isFetching}
        error={query.error}
        onRetry={() => void query.refetch()}
        sort={String(list.params.sort ?? '')}
        onSortChange={list.setSort}
        meta={query.data?.meta}
        onPageChange={list.setPage}
        empty={
          <EmptyState
            icon={<GitBranch className="h-5 w-5" />}
            title="No departments"
            description="Departments organise users, for example Operations, Finance or Workshop."
            action={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New department</Button>}
          />
        }
      />

      {editing !== undefined && <DepartmentForm department={editing} onClose={() => setEditing(undefined)} />}

      <ConfirmDialog
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        title={`Delete ${deleting?.name ?? 'department'}?`}
        description="Departments with users can't be deleted. Reassign the users or deactivate the department instead."
        confirmLabel="Delete department"
        tone="danger"
        loading={remove.isPending}
        error={deleteError}
        onConfirm={async () => {
          if (!deleting) return;
          try {
            await remove.mutateAsync(deleting.id);
            toast.success('Department deleted');
            setDeleting(null);
          } catch (e) {
            setDeleteError(isApiError(e) ? e.message : 'Delete failed');
          }
        }}
      />
    </Card>
  );
}
