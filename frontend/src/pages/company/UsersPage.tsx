import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Plus, Users } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { branches, departments } from '@/api/resources';
import { useRoles, useSaveUser, useUsers } from '@/api/users';
import { Badge, StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Checkbox, Input, Select } from '@/components/ui/Form';
import { Avatar, SearchInput } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import { ROLE_LABELS } from '@/lib/permissions';
import { useListState } from '@/lib/useListState';
import { timeAgo } from '@/lib/utils';
import type { RoleName, User } from '@/types/models';

const schema = z.object({
  name: z.string().trim().min(1, 'Enter a name').max(150),
  email: z.string().trim().email('Enter a valid email'),
  phone: z.string().trim().max(40),
  job_title: z.string().trim().max(120),
  branch_id: z.string(),
  department_id: z.string(),
  roles: z.array(z.string()).min(1, 'Select at least one role'),
});
type FormValues = z.infer<typeof schema>;

export function useStructureOptions() {
  const b = branches.useList({ per_page: 100, sort: 'name', is_active: 1 });
  const d = departments.useList({ per_page: 100, sort: 'name', is_active: 1 });
  return {
    branches: (b.data?.data ?? []).map((x) => ({ value: x.id, label: x.name })),
    departments: (d.data?.data ?? []).map((x) => ({ value: x.id, label: x.name })),
  };
}

function InviteUserModal({ onClose }: { onClose: () => void }) {
  const save = useSaveUser();
  const roles = useRoles();
  const structure = useStructureOptions();
  const toast = useToast();
  const navigate = useNavigate();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { name: '', email: '', phone: '', job_title: '', branch_id: '', department_id: '', roles: [] },
  });

  const onSubmit = handleSubmit(async (v) => {
    try {
      const user = await save.mutateAsync({
        input: {
          name: v.name,
          email: v.email,
          phone: v.phone || null,
          job_title: v.job_title || null,
          branch_id: v.branch_id ? Number(v.branch_id) : null,
          department_id: v.department_id ? Number(v.department_id) : null,
          roles: v.roles as RoleName[],
        },
      });
      toast.success('Invitation sent', `${user.email} will receive a link to set their password.`);
      onClose();
      navigate(`/app/users/${user.id}`);
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  return (
    <Modal
      open
      onClose={onClose}
      locked={save.isPending}
      size="lg"
      title="Invite a user"
      description="They'll receive an email to choose their own password. Administrators never see passwords."
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>Cancel</Button>
          <Button type="submit" form="invite-form" loading={save.isPending}>Send invitation</Button>
        </>
      }
    >
      <form id="invite-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Full name" required error={errors.name?.message} {...register('name')} />
        <Input label="Email" type="email" required error={errors.email?.message} {...register('email')} />
        <Input label="Phone" type="tel" error={errors.phone?.message} {...register('phone')} />
        <Input label="Job title" error={errors.job_title?.message} {...register('job_title')} />
        <Select label="Branch" placeholder="None" options={structure.branches} error={errors.branch_id?.message} {...register('branch_id')} />
        <Select label="Department" placeholder="None" options={structure.departments} error={errors.department_id?.message} {...register('department_id')} />
        <fieldset className="sm:col-span-2">
          <legend className="mb-2 text-[13px] font-semibold text-ink">
            Roles <span className="text-danger">*</span>
          </legend>
          <div className="grid gap-3 sm:grid-cols-2">
            {(roles.data ?? []).map((r) => (
              <Checkbox key={r.name} value={r.name} label={r.label} description={r.description} {...register('roles')} />
            ))}
          </div>
          {errors.roles && <p className="mt-2 text-xs font-medium text-danger">{errors.roles.message}</p>}
        </fieldset>
      </form>
    </Modal>
  );
}

export default function UsersPage() {
  const canCreate = usePermission('users.create');
  const navigate = useNavigate();
  const list = useListState({ sort: 'name', filters: ['status', 'role', 'branch_id'] });
  const query = useUsers(list.params);
  const roles = useRoles();
  const structure = useStructureOptions();
  const [inviting, setInviting] = useState(false);

  const columns: Column<User>[] = [
    {
      key: 'name',
      header: 'User',
      sortKey: 'name',
      cell: (u) => (
        <div className="flex items-center gap-3">
          <Avatar name={u.name} size="sm" />
          <div className="min-w-0">
            <div className="truncate font-semibold">{u.name}</div>
            <div className="truncate text-xs text-ink-faint">{u.email}</div>
          </div>
        </div>
      ),
    },
    {
      key: 'roles',
      header: 'Roles',
      cell: (u) => (
        <div className="flex flex-wrap gap-1">
          {(u.roles ?? []).map((r) => (
            <Badge key={r} tone={r === 'company_admin' ? 'accent' : 'brand'}>{ROLE_LABELS[r] ?? r}</Badge>
          ))}
        </div>
      ),
    },
    { key: 'branch', header: 'Branch', cell: (u) => u.branch?.name ?? <span className="text-ink-faint">—</span> },
    { key: 'status', header: 'Status', sortKey: 'status', cell: (u) => <StatusBadge status={u.status} /> },
    { key: 'last_login', header: 'Last sign-in', sortKey: 'last_login_at', cell: (u) => <span className="text-ink-muted">{timeAgo(u.last_login_at)}</span> },
  ];

  return (
    <>
      <PageHeader
        title="Users & Permissions"
        description="Invite your team, assign roles and control access to each module."
        actions={canCreate && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setInviting(true)}>Invite user</Button>}
      />
      <Card>
        <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
          <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Search name, email, phone…" />
          <Select
            containerClassName="w-44"
            aria-label="Role"
            placeholder="All roles"
            options={(roles.data ?? []).map((r) => ({ value: r.name, label: r.label }))}
            value={String(list.params.role ?? '')}
            onChange={(e) => list.setFilter('role', e.target.value)}
          />
          <Select
            containerClassName="w-40"
            aria-label="Status"
            placeholder="Any status"
            options={[{ value: 'ACTIVE', label: 'Active' }, { value: 'INACTIVE', label: 'Inactive' }, { value: 'PENDING', label: 'Pending' }]}
            value={String(list.params.status ?? '')}
            onChange={(e) => list.setFilter('status', e.target.value)}
          />
          <Select
            containerClassName="w-44"
            aria-label="Branch"
            placeholder="All branches"
            options={structure.branches}
            value={String(list.params.branch_id ?? '')}
            onChange={(e) => list.setFilter('branch_id', e.target.value)}
          />
        </div>
        <DataTable
          columns={columns}
          rows={query.data?.data}
          rowKey={(u) => u.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          onRetry={() => void query.refetch()}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(u) => navigate(`/app/users/${u.id}`)}
          empty={
            <EmptyState
              icon={<Users className="h-5 w-5" />}
              title="No users match"
              description="Clear the filters or invite someone new."
              action={canCreate && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setInviting(true)}>Invite user</Button>}
            />
          }
        />
      </Card>
      {inviting && <InviteUserModal onClose={() => setInviting(false)} />}
    </>
  );
}
