import { useEffect, useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Building2, Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { branches, type BranchInput } from '@/api/resources';
import { useUsers } from '@/api/users';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Checkbox, Input, Select } from '@/components/ui/Form';
import { SearchInput } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { applyApiErrors } from '@/lib/forms';
import { useListState } from '@/lib/useListState';
import { countryName, countryOptions } from '@/lib/utils';
import type { Branch } from '@/types/models';

const optionalNumber = (min: number, max: number) =>
  z.union([z.literal(''), z.coerce.number().min(min).max(max)]).transform((v) => (v === '' ? null : v));

const schema = z
  .object({
    name: z.string().trim().min(1, 'Enter a branch name').max(150),
    code: z.string().trim().min(1, 'Enter a short code').max(30).regex(/^[A-Za-z0-9_-]+$/, 'Letters, numbers, dashes and underscores only'),
    email: z.union([z.literal(''), z.string().trim().email('Enter a valid email')]),
    phone: z.string().trim().max(40),
    address: z.string().trim().max(255),
    city: z.string().trim().max(120),
    country: z.string(),
    latitude: optionalNumber(-90, 90),
    longitude: optionalNumber(-180, 180),
    manager_user_id: z.string(),
    is_headquarters: z.boolean(),
    is_active: z.boolean(),
  })
  .refine((v) => (v.latitude === null) === (v.longitude === null), { path: ['longitude'], message: 'Enter both latitude and longitude, or neither' });

type FormInput = z.input<typeof schema>;
type FormOutput = z.output<typeof schema>;

function BranchForm({ branch, onClose }: { branch: Branch | null; onClose: () => void }) {
  const save = branches.useSave();
  const toast = useToast();
  const countries = useMemo(countryOptions, []);
  const managers = useUsers({ per_page: 100, status: 'ACTIVE', sort: 'name' });

  const { register, handleSubmit, setError, formState: { errors } } = useForm<FormInput, unknown, FormOutput>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: branch?.name ?? '',
      code: branch?.code ?? '',
      email: branch?.email ?? '',
      phone: branch?.phone ?? '',
      address: branch?.address ?? '',
      city: branch?.city ?? '',
      country: branch?.country ?? '',
      latitude: branch?.latitude?.toString() ?? '',
      longitude: branch?.longitude?.toString() ?? '',
      manager_user_id: branch?.manager?.id.toString() ?? '',
      is_headquarters: branch?.is_headquarters ?? false,
      is_active: branch?.is_active ?? true,
    },
  });

  const onSubmit = handleSubmit(async (v) => {
    const input: BranchInput = {
      ...v,
      email: v.email || null,
      phone: v.phone || null,
      address: v.address || null,
      city: v.city || null,
      country: v.country || null,
      manager_user_id: v.manager_user_id ? Number(v.manager_user_id) : null,
    };
    try {
      await save.mutateAsync({ ...(branch ? { id: branch.id } : {}), input });
      toast.success(branch ? 'Branch updated' : 'Branch created');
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
      title={branch ? `Edit ${branch.name}` : 'New branch'}
      description="Branches group vehicles, drivers and users by location."
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>Cancel</Button>
          <Button type="submit" form="branch-form" loading={save.isPending}>{branch ? 'Save changes' : 'Create branch'}</Button>
        </>
      }
    >
      <form id="branch-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Name" required error={errors.name?.message} {...register('name')} />
        <Input label="Code" required hint="Unique within your company, e.g. CAS" error={errors.code?.message} {...register('code')} className="uppercase" />
        <Input label="Email" type="email" error={errors.email?.message} {...register('email')} />
        <Input label="Phone" type="tel" error={errors.phone?.message} {...register('phone')} />
        <Input containerClassName="sm:col-span-2" label="Address" error={errors.address?.message} {...register('address')} />
        <Input label="City" error={errors.city?.message} {...register('city')} />
        <Select label="Country" placeholder="—" options={countries} error={errors.country?.message} {...register('country')} />
        <Input label="Latitude" inputMode="decimal" placeholder="33.5731" error={errors.latitude?.message} {...register('latitude')} />
        <Input label="Longitude" inputMode="decimal" placeholder="-7.5898" error={errors.longitude?.message} {...register('longitude')} />
        <Select
          containerClassName="sm:col-span-2"
          label="Branch manager"
          placeholder={managers.isLoading ? 'Loading users…' : 'No manager'}
          options={(managers.data?.data ?? []).map((u) => ({ value: u.id, label: `${u.name} (${u.email})` }))}
          error={errors.manager_user_id?.message}
          {...register('manager_user_id')}
        />
        <div className="flex flex-col gap-3 sm:col-span-2">
          <Checkbox label="Headquarters" description="Only one branch can be the headquarters; setting this replaces the current one." {...register('is_headquarters')} />
          <Checkbox label="Active" description="Inactive branches can't receive new vehicles, drivers or users." {...register('is_active')} />
        </div>
      </form>
    </Modal>
  );
}

export default function BranchesPage() {
  const canManage = usePermission('branches.manage');
  const list = useListState({ sort: 'name' });
  const query = branches.useList(list.params);
  const remove = branches.useRemove();
  const toast = useToast();
  const [editing, setEditing] = useState<Branch | null | undefined>(undefined);
  const [deleting, setDeleting] = useState<Branch | null>(null);
  const [deleteError, setDeleteError] = useState<string>();

  useEffect(() => setDeleteError(undefined), [deleting]);

  const columns: Column<Branch>[] = [
    {
      key: 'name',
      header: 'Branch',
      sortKey: 'name',
      cell: (b) => (
        <div className="flex items-center gap-2">
          <span className="font-semibold">{b.name}</span>
          {b.is_headquarters && <Badge tone="accent"><Star className="h-3 w-3" /> HQ</Badge>}
        </div>
      ),
    },
    { key: 'code', header: 'Code', sortKey: 'code', cell: (b) => <code className="rounded bg-surface-sunken px-1.5 py-0.5 text-xs font-semibold">{b.code}</code> },
    { key: 'city', header: 'Location', sortKey: 'city', cell: (b) => <span className="text-ink-muted">{[b.city, b.country ? countryName(b.country) : null].filter(Boolean).join(', ') || '—'}</span> },
    { key: 'manager', header: 'Manager', cell: (b) => b.manager?.name ?? <span className="text-ink-faint">—</span> },
    { key: 'users', header: 'Users', cell: (b) => <span className="tabular">{b.users_count ?? 0}</span> },
    { key: 'status', header: 'Status', cell: (b) => <Badge tone={b.is_active ? 'success' : 'neutral'} dot>{b.is_active ? 'Active' : 'Inactive'}</Badge> },
    ...(canManage
      ? [{
          key: 'actions',
          header: <span className="sr-only">Actions</span>,
          className: 'text-right',
          cell: (b: Branch) => (
            <div className="flex justify-end gap-1">
              <Button variant="ghost" size="icon" aria-label={`Edit ${b.name}`} onClick={() => setEditing(b)}><Pencil className="h-4 w-4" /></Button>
              <Button variant="ghost" size="icon" aria-label={`Delete ${b.name}`} onClick={() => setDeleting(b)}><Trash2 className="h-4 w-4" /></Button>
            </div>
          ),
        }]
      : []),
  ];

  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
        <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Search branches…" />
        {canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New branch</Button>}
      </div>
      <DataTable
        columns={columns}
        rows={query.data?.data}
        rowKey={(b) => b.id}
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
            icon={<Building2 className="h-5 w-5" />}
            title={list.params.search ? 'No matching branches' : 'No branches yet'}
            description="Create a branch for each depot, office or operating base."
            action={canManage && !list.params.search && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>New branch</Button>}
          />
        }
      />

      {editing !== undefined && <BranchForm branch={editing} onClose={() => setEditing(undefined)} />}

      <ConfirmDialog
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        title={`Delete ${deleting?.name ?? 'branch'}?`}
        description="Branches with users or departments can't be deleted. Deactivate them instead to keep history intact."
        confirmLabel="Delete branch"
        tone="danger"
        loading={remove.isPending}
        error={deleteError}
        onConfirm={async () => {
          if (!deleting) return;
          try {
            await remove.mutateAsync(deleting.id);
            toast.success('Branch deleted');
            setDeleting(null);
          } catch (e) {
            setDeleteError(isApiError(e) ? e.message : 'Delete failed');
          }
        }}
      />
    </Card>
  );
}
