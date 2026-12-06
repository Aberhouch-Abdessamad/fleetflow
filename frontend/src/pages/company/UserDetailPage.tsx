import { useEffect, useMemo, useState } from 'react';
import { useParams } from 'react-router';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { KeyRound, Lock, Power, ShieldCheck } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { usePermission } from '@/auth/usePermission';
import { usePermissionGroups, useRoles, useSaveUser, useSendPasswordReset, useSetUserActive, useSyncPermissions, useSyncRoles, useUser } from '@/api/users';
import { Badge, StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardFooter, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Checkbox, Input, Select } from '@/components/ui/Form';
import { Avatar, DetailRow } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { applyApiErrors } from '@/lib/forms';
import { cn, formatDateTime, humanize } from '@/lib/utils';
import type { RoleName, User } from '@/types/models';
import { useStructureOptions } from './UsersPage';

const schema = z.object({
  name: z.string().trim().min(1, 'Enter a name').max(150),
  email: z.string().trim().email('Enter a valid email'),
  phone: z.string().trim().max(40),
  job_title: z.string().trim().max(120),
  branch_id: z.string(),
  department_id: z.string(),
});
type FormValues = z.infer<typeof schema>;

function ProfileCard({ user, canEdit }: { user: User; canEdit: boolean }) {
  const save = useSaveUser();
  const structure = useStructureOptions();
  const toast = useToast();
  const { register, handleSubmit, reset, setError, formState: { errors, isDirty } } = useForm<FormValues>({ resolver: zodResolver(schema) });

  useEffect(() => {
    reset({
      name: user.name,
      email: user.email,
      phone: user.phone ?? '',
      job_title: user.job_title ?? '',
      branch_id: user.branch?.id.toString() ?? '',
      department_id: user.department?.id.toString() ?? '',
    });
  }, [user, reset]);

  const onSubmit = handleSubmit(async (v) => {
    try {
      await save.mutateAsync({
        id: user.id,
        input: {
          name: v.name,
          email: v.email,
          phone: v.phone || null,
          job_title: v.job_title || null,
          branch_id: v.branch_id ? Number(v.branch_id) : null,
          department_id: v.department_id ? Number(v.department_id) : null,
        },
      });
      toast.success('User updated');
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  return (
    <Card>
      <form onSubmit={onSubmit} noValidate>
        <CardHeader title="Profile" />
        <CardBody>
          <fieldset disabled={!canEdit} className="grid gap-4 sm:grid-cols-2">
            <Input label="Full name" required error={errors.name?.message} {...register('name')} />
            <Input label="Email" type="email" required error={errors.email?.message} {...register('email')} />
            <Input label="Phone" type="tel" error={errors.phone?.message} {...register('phone')} />
            <Input label="Job title" error={errors.job_title?.message} {...register('job_title')} />
            <Select label="Branch" placeholder="None" options={structure.branches} error={errors.branch_id?.message} {...register('branch_id')} />
            <Select label="Department" placeholder="None" options={structure.departments} error={errors.department_id?.message} {...register('department_id')} />
          </fieldset>
        </CardBody>
        {canEdit && (
          <CardFooter>
            <Button variant="secondary" disabled={!isDirty} onClick={() => reset()}>Discard</Button>
            <Button type="submit" disabled={!isDirty} loading={save.isPending}>Save changes</Button>
          </CardFooter>
        )}
      </form>
    </Card>
  );
}

function AccessCard({ user, canAssign }: { user: User; canAssign: boolean }) {
  const me = useCurrentUser();
  const roles = useRoles();
  const groups = usePermissionGroups();
  const syncRoles = useSyncRoles();
  const syncPermissions = useSyncPermissions();
  const toast = useToast();

  const [selectedRoles, setSelectedRoles] = useState<RoleName[]>(user.roles ?? []);
  const [direct, setDirect] = useState<string[]>(user.direct_permissions ?? []);

  useEffect(() => {
    setSelectedRoles(user.roles ?? []);
    setDirect(user.direct_permissions ?? []);
  }, [user]);

  const fromRoles = useMemo(() => {
    const set = new Set<string>();
    (roles.data ?? []).filter((r) => selectedRoles.includes(r.name)).forEach((r) => r.permissions.forEach((p) => set.add(p)));
    return set;
  }, [roles.data, selectedRoles]);

  const rolesChanged = JSON.stringify([...selectedRoles].sort()) !== JSON.stringify([...(user.roles ?? [])].sort());
  const directChanged = JSON.stringify([...direct].sort()) !== JSON.stringify([...(user.direct_permissions ?? [])].sort());

  const saveAccess = async () => {
    try {
      if (rolesChanged) await syncRoles.mutateAsync({ id: user.id, roles: selectedRoles });
      // Do not keep direct grants that are now covered by a role.
      if (directChanged) {
        await syncPermissions.mutateAsync({ id: user.id, permissions: direct.filter((p) => !fromRoles.has(p)) });
      }
      toast.success('Access updated');
    } catch (e) {
      toast.apiError(e, 'Access could not be updated');
    }
  };

  return (
    <Card>
      <CardHeader
        title="Roles & permissions"
        description="Roles grant a standard set of permissions. Add individual permissions for exceptions."
      />
      <CardBody className="space-y-6">
        <fieldset disabled={!canAssign}>
          <legend className="mb-3 text-[13px] font-semibold">Roles</legend>
          <div className="grid gap-3 sm:grid-cols-2">
            {(roles.data ?? []).map((r) => (
              <Checkbox
                key={r.name}
                label={r.label}
                description={r.description}
                checked={selectedRoles.includes(r.name)}
                disabled={!canAssign || (r.name === 'company_admin' && user.id === me.id)}
                onChange={(e) => setSelectedRoles((s) => (e.target.checked ? [...s, r.name] : s.filter((x) => x !== r.name)))}
              />
            ))}
          </div>
        </fieldset>

        <div>
          <h3 className="mb-1 text-[13px] font-semibold">Effective permissions</h3>
          <p className="mb-3 text-xs text-ink-muted">
            <ShieldCheck className="mr-1 inline h-3.5 w-3.5 text-success" />
            granted by a role · tick a box to grant a permission directly. You can only grant permissions you hold yourself.
          </p>
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {(groups.data ?? []).map((g) => (
              <div key={g.group} className="rounded-xl border border-line p-3">
                <div className="mb-2 text-xs font-medium text-ink-muted">{humanize(g.group)}</div>
                <ul className="space-y-1.5">
                  {g.permissions.map((p) => {
                    const viaRole = fromRoles.has(p);
                    const mine = me.permissions.includes(p);
                    return (
                      <li key={p} className="flex items-center gap-2 text-[13px]">
                        {viaRole ? (
                          <ShieldCheck className="h-4 w-4 shrink-0 text-success" aria-label="Granted by role" />
                        ) : (
                          <input
                            type="checkbox"
                            className="h-4 w-4 shrink-0 accent-[var(--brand)]"
                            aria-label={`Grant ${p}`}
                            checked={direct.includes(p)}
                            disabled={!canAssign || !mine}
                            title={!mine ? 'You do not hold this permission' : undefined}
                            onChange={(e) => setDirect((d) => (e.target.checked ? [...d, p] : d.filter((x) => x !== p)))}
                          />
                        )}
                        <span className={cn(viaRole || direct.includes(p) ? 'text-ink' : 'text-ink-faint')}>{humanize(p.split('.').slice(1).join(' ') || p)}</span>
                      </li>
                    );
                  })}
                </ul>
              </div>
            ))}
          </div>
        </div>
      </CardBody>
      {canAssign && (
        <CardFooter>
          <Button
            variant="secondary"
            disabled={!rolesChanged && !directChanged}
            onClick={() => {
              setSelectedRoles(user.roles ?? []);
              setDirect(user.direct_permissions ?? []);
            }}
          >
            Discard
          </Button>
          <Button
            disabled={(!rolesChanged && !directChanged) || selectedRoles.length === 0}
            loading={syncRoles.isPending || syncPermissions.isPending}
            onClick={() => void saveAccess()}
          >
            Save access
          </Button>
        </CardFooter>
      )}
    </Card>
  );
}

export default function UserDetailPage() {
  const id = Number(useParams().id);
  const me = useCurrentUser();
  const { data: user, error, isLoading, refetch } = useUser(id);
  const canEdit = usePermission('users.update');
  const canAssign = usePermission('users.assign_roles');
  const canDeactivate = usePermission('users.deactivate');
  const canReset = usePermission('users.reset_password');
  const setActive = useSetUserActive();
  const sendReset = useSendPasswordReset();
  const toast = useToast();
  const [confirm, setConfirm] = useState<'deactivate' | 'activate' | 'reset' | null>(null);
  const [confirmError, setConfirmError] = useState<string>();

  useEffect(() => setConfirmError(undefined), [confirm]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !user) return <Card><CardSkeleton lines={8} /></Card>;

  const isSelf = user.id === me.id;

  const runConfirm = async () => {
    try {
      if (confirm === 'reset') {
        const r = await sendReset.mutateAsync(user.id);
        toast.success(r.message);
      } else if (confirm) {
        await setActive.mutateAsync({ id: user.id, active: confirm === 'activate' });
        toast.success(confirm === 'activate' ? 'User activated' : 'User deactivated');
      }
      setConfirm(null);
    } catch (e) {
      setConfirmError(isApiError(e) ? e.message : 'Action failed');
    }
  };

  return (
    <>
      <PageHeader
        breadcrumbs={[{ label: 'Users & Permissions', to: '/app/users' }, { label: user.name }]}
        title={
          <span className="flex items-center gap-3">
            <Avatar name={user.name} />
            {user.name}
            {isSelf && <Badge tone="info">You</Badge>}
          </span>
        }
        description={user.job_title ?? user.email}
        actions={
          <>
            <StatusBadge status={user.status} />
            {canReset && user.status === 'ACTIVE' && (
              <Button variant="secondary" icon={<KeyRound className="h-4 w-4" />} onClick={() => setConfirm('reset')}>
                Send password reset
              </Button>
            )}
            {canDeactivate && !isSelf && user.status !== 'INACTIVE' && (
              <Button variant="danger-soft" icon={<Lock className="h-4 w-4" />} onClick={() => setConfirm('deactivate')}>
                Deactivate
              </Button>
            )}
            {canDeactivate && user.status === 'INACTIVE' && (
              <Button icon={<Power className="h-4 w-4" />} onClick={() => setConfirm('activate')}>
                Activate
              </Button>
            )}
          </>
        }
      />

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <ProfileCard user={user} canEdit={canEdit} />
          <AccessCard user={user} canAssign={canAssign} />
        </div>
        <Card className="h-fit">
          <CardHeader title="Account" />
          <CardBody className="py-1">
            <dl className="divide-y divide-line">
              <DetailRow label="Status"><StatusBadge status={user.status} /></DetailRow>
              <DetailRow label="Last sign-in">{formatDateTime(user.last_login_at)}</DetailRow>
              <DetailRow label="Created">{formatDateTime(user.created_at)}</DetailRow>
            </dl>
          </CardBody>
        </Card>
      </div>

      <ConfirmDialog
        open={confirm !== null}
        onClose={() => setConfirm(null)}
        onConfirm={runConfirm}
        loading={setActive.isPending || sendReset.isPending}
        error={confirmError}
        tone={confirm === 'deactivate' ? 'danger' : 'primary'}
        title={confirm === 'reset' ? 'Send a password reset link?' : confirm === 'activate' ? `Activate ${user.name}?` : `Deactivate ${user.name}?`}
        description={
          confirm === 'reset'
            ? `${user.email} will receive a link to choose a new password.`
            : confirm === 'activate'
              ? 'The user will be able to sign in again with their existing password.'
              : 'The user is signed out of every device immediately and can no longer sign in. Their history is kept.'
        }
        confirmLabel={confirm === 'reset' ? 'Send link' : confirm === 'activate' ? 'Activate' : 'Deactivate'}
      />
    </>
  );
}
