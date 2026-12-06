import { useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { BadgeCheck, Camera, Pencil, Trash2, UserPlus } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useDeleteDriver, useDriver, useDriverAction, useFleetOptions, useUploadDriverPhoto } from '@/api/fleet';
import { BlockerList } from '@/components/domain/BlockerList';
import { DocumentsPanel } from '@/components/domain/DocumentsPanel';
import { ProtectedImage } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Select } from '@/components/ui/Form';
import { Avatar, DetailRow, Tabs } from '@/components/ui/Misc';
import { KeyFacts, PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { useTab } from '@/lib/useTab';
import { formatDate, humanize } from '@/lib/utils';
import type { Driver, DriverStatus } from '@/types/models';
import { DriverForm } from './DriverForm';

const TABS = ['overview', 'documents'] as const;

const MANUAL: Record<DriverStatus, DriverStatus[]> = {
  AVAILABLE: ['ON_LEAVE', 'SUSPENDED', 'INACTIVE'],
  ON_LEAVE: ['AVAILABLE', 'SUSPENDED', 'INACTIVE'],
  SUSPENDED: ['AVAILABLE', 'INACTIVE'],
  INACTIVE: ['AVAILABLE'],
  ASSIGNED: [],
  ON_DUTY: [],
};

function Photo({ driver, canManage }: { driver: Driver; canManage: boolean }) {
  const upload = useUploadDriverPhoto(driver.id);
  const toast = useToast();
  const input = useRef<HTMLInputElement>(null);
  return (
    <div className="relative">
      {driver.photo ? <ProtectedImage url={driver.photo.url} alt="" className="h-16 w-16 rounded-xl" /> : <Avatar name={driver.full_name} size="lg" />}
      {canManage && (
        <>
          <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={(e) => {
            const f = e.target.files?.[0];
            if (f) upload.mutate(f, { onSuccess: () => toast.success('Photo updated'), onError: (err) => toast.apiError(err) });
            e.target.value = '';
          }} />
          <button type="button" aria-label="Change photo" onClick={() => input.current?.click()} className="absolute -bottom-1 -right-1 rounded-lg border border-line bg-surface p-1 shadow">
            <Camera className="h-3.5 w-3.5" />
          </button>
        </>
      )}
    </div>
  );
}

export default function DriverDetailPage() {
  const id = Number(useParams().id);
  const navigate = useNavigate();
  const { data: driver, error, isLoading, refetch } = useDriver(id);
  const options = useFleetOptions();
  const canManage = usePermission('drivers.manage');
  const canDocs = usePermission('driver_documents.manage');
  const action = useDriverAction(id);
  const del = useDeleteDriver();
  const toast = useToast();
  const [tab, setTab] = useTab(TABS, 'overview');
  const [editing, setEditing] = useState(false);
  const [confirm, setConfirm] = useState<'approve' | 'invite' | 'delete' | DriverStatus | null>(null);
  const [nextStatus, setNextStatus] = useState('');
  const [err, setErr] = useState<string>();

  useEffect(() => setErr(undefined), [confirm]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !driver) return <Card><CardSkeleton lines={8} /></Card>;

  const run = async (reason: string) => {
    try {
      if (confirm === 'approve') await action.mutateAsync({ action: 'approve' });
      else if (confirm === 'invite') await action.mutateAsync({ action: 'account', mode: 'invite' });
      else if (confirm === 'delete') {
        await del.mutateAsync(driver.id);
        navigate('/app/drivers');
      } else if (confirm) await action.mutateAsync({ action: 'status', status: confirm, ...(reason ? { reason } : {}) });
      toast.success('Done');
      setConfirm(null);
      setNextStatus('');
    } catch (e) {
      setErr(isApiError(e) ? [e.message, ...(e.errors.status ?? [])].join(' — ') : 'Failed');
    }
  };

  const statusTargets = driver.is_approved ? MANUAL[driver.status] : [];

  return (
    <>
      <PageHeader
        breadcrumbs={[{ label: 'Drivers', to: '/app/drivers' }, { label: driver.full_name }]}
        title={
          <span className="flex items-center gap-4">
            <Photo driver={driver} canManage={canManage} />
            <span>
              {driver.full_name}
              <span className="mt-1 flex gap-2">{driver.is_approved ? <DomainStatus status={driver.status} /> : <Badge tone="warning" dot>Pending approval</Badge>}</span>
            </span>
          </span>
        }
        actions={canManage && (
          <>
            {!driver.is_approved && <Button icon={<BadgeCheck className="h-4 w-4" />} onClick={() => setConfirm('approve')}>Approve driver</Button>}
            {statusTargets.length > 0 && (
              <Select
                containerClassName="w-48"
                aria-label="Change status"
                placeholder="Change status…"
                options={statusTargets.map((s) => ({ value: s, label: humanize(s.toLowerCase()) }))}
                value={nextStatus}
                onChange={(e) => {
                  setNextStatus(e.target.value);
                  if (e.target.value) setConfirm(e.target.value as DriverStatus);
                }}
              />
            )}
            <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setEditing(true)}>Edit</Button>
            <Button variant="ghost" size="icon" aria-label="Delete driver" onClick={() => setConfirm('delete')}><Trash2 className="h-4 w-4" /></Button>
          </>
        )}
      />

      <KeyFacts items={[
        { label: 'Phone', value: driver.phone, hint: driver.email ?? undefined },
        { label: 'Licence', value: driver.license_number, hint: driver.effective_license_categories.length ? `Categories ${driver.effective_license_categories.join(', ')}` : undefined },
        {
          label: 'Licence expiry',
          value: <span className={driver.license_days_left !== null && driver.license_days_left < 0 ? 'text-danger' : driver.license_days_left !== null && driver.license_days_left <= 30 ? 'text-warning' : undefined}>{formatDate(driver.license_expiry)}</span>,
          hint: driver.license_days_left !== null ? (driver.license_days_left < 0 ? 'Expired' : `${driver.license_days_left} days left`) : undefined,
        },
        { label: 'Branch', value: driver.branch?.name ?? '—' },
        { label: 'Portal account', value: driver.user ? 'Linked' : <span className="font-normal text-ink-faint">None</span>, hint: driver.user?.email },
      ]} />

      <Tabs variant="underline" className="mb-6" value={tab} onChange={setTab} items={TABS.map((t) => ({ value: t, label: humanize(t) }))} />

      {tab === 'overview' && (
        <div className="grid items-start gap-6 xl:grid-cols-3">
          <Card className="xl:col-span-2">
            <CardHeader title="Profile" />
            <CardBody className="py-1">
              <dl className="grid divide-y divide-line md:grid-cols-2 md:divide-y-0">
                <div className="divide-y divide-line md:pr-6">
                  <DetailRow label="Phone">{driver.phone}</DetailRow>
                  <DetailRow label="Email">{driver.email ?? '—'}</DetailRow>
                  <DetailRow label="Address">{driver.address ?? '—'}</DetailRow>
                  <DetailRow label="Employee #">{driver.employee_number ?? '—'}</DetailRow>
                  <DetailRow label="Employed since">{formatDate(driver.employment_date)}</DetailRow>
                  <DetailRow label="Branch">{driver.branch?.name ?? '—'}</DetailRow>
                </div>
                <div className="divide-y divide-line md:pl-6">
                  <DetailRow label="Licence">{driver.license_number}</DetailRow>
                  <DetailRow label="Categories">
                    <span className="flex flex-wrap gap-1">{driver.license_categories.map((c) => <Badge key={c} tone="brand">{c}</Badge>)}</span>
                    <span className="mt-1 block text-xs text-ink-faint">Can drive: {driver.effective_license_categories.join(', ')}</span>
                  </DetailRow>
                  <DetailRow label="Licence expiry">
                    {formatDate(driver.license_expiry)}
                    {driver.license_days_left !== null && driver.license_days_left <= 30 && <Badge tone={driver.license_days_left < 0 ? 'danger' : 'warning'} className="ml-2">{driver.license_days_left < 0 ? 'Expired' : `${driver.license_days_left} days left`}</Badge>}
                  </DetailRow>
                  <DetailRow label="Emergency">{driver.emergency_contact_name ? `${driver.emergency_contact_name} · ${driver.emergency_contact_phone ?? ''}` : '—'}</DetailRow>
                  {driver.status_reason && <DetailRow label="Status note">{driver.status_reason}</DetailRow>}
                </div>
              </dl>
            </CardBody>
          </Card>
          <div className="space-y-4">
            <BlockerList blockers={driver.blockers} title={driver.is_approved ? 'Cannot be assigned to trips' : 'Before approval'} readyText={driver.is_approved ? 'Ready to be assigned to trips' : 'Ready to be approved'} />
            <Card>
              <CardHeader title="Driver portal" />
              <CardBody>
                {driver.user ? (
                  <p className="text-sm text-ink-muted">Signs in as <strong className="text-ink">{driver.user.email}</strong> ({humanize(driver.user.status.toLowerCase())}).</p>
                ) : (
                  <div className="space-y-3 text-sm text-ink-muted">
                    <p>No portal account. The driver can't see assignments or record trips without one.</p>
                    {canManage && <Button size="sm" variant="secondary" icon={<UserPlus className="h-4 w-4" />} disabled={!driver.email} title={driver.email ? undefined : 'Add an email first'} onClick={() => setConfirm('invite')}>Invite by email</Button>}
                  </div>
                )}
              </CardBody>
            </Card>
          </div>
        </div>
      )}
      {tab === 'documents' && <DocumentsPanel owner="drivers" ownerId={driver.id} types={options.data?.driver_document_types ?? []} canManage={canDocs} />}

      {editing && <DriverForm driver={driver} onClose={() => setEditing(false)} />}

      {confirm && (
        <ConfirmDialog
          open
          onClose={() => { setConfirm(null); setNextStatus(''); }}
          title={
            confirm === 'approve' ? 'Approve this driver?' : confirm === 'invite' ? 'Invite to the driver portal?' : confirm === 'delete' ? `Delete ${driver.full_name}?` : `Change status to ${humanize(confirm.toLowerCase())}?`
          }
          description={
            confirm === 'approve' ? 'Approval requires a valid licence and verified mandatory documents. The driver becomes available for trips.'
              : confirm === 'invite' ? `${driver.email} will receive a link to set a password.`
              : confirm === 'delete' ? 'Only drivers without any trip history can be deleted. Otherwise set them inactive.'
              : 'Drivers with upcoming trips must be reassigned first.'
          }
          confirmLabel={confirm === 'approve' ? 'Approve' : confirm === 'invite' ? 'Send invitation' : confirm === 'delete' ? 'Delete' : 'Change status'}
          tone={confirm === 'delete' || confirm === 'SUSPENDED' ? 'danger' : 'primary'}
          loading={action.isPending || del.isPending}
          error={err}
          {...(confirm === 'SUSPENDED' || confirm === 'ON_LEAVE' ? { reason: { label: 'Reason', minLength: 3 } } : {})}
          onConfirm={run}
        />
      )}
    </>
  );
}
