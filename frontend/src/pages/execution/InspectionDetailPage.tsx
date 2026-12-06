import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { Check, CheckCircle2, Minus, ShieldAlert, Wrench, X } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useInspection, useReviewInspection } from '@/api/execution';
import { ProtectedImage } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DetailRow } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDateTime, humanize } from '@/lib/utils';

const TONES = { PASSED: 'success', NEEDS_REVIEW: 'warning', FAILED: 'danger', REVIEWED: 'info' } as const;

export default function InspectionDetailPage() {
  const id = Number(useParams().id);
  const { data: insp, error, isLoading, refetch } = useInspection(id);
  const canManage = usePermission('inspections.manage');
  const action = useReviewInspection(id);
  const toast = useToast();
  const [confirm, setConfirm] = useState<{ kind: 'review' } | { kind: 'resolve'; issueId: number } | null>(null);
  const [err, setErr] = useState<string>();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !insp) return <Card><CardSkeleton lines={8} /></Card>;

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Inspections', to: '/app/inspections' }, { label: insp.reference }]}
        title={<span className="flex items-center gap-3">{insp.reference} <DomainStatus status={insp.status} tones={TONES} /></span>}
        description={`${humanize(insp.type.toLowerCase())} · ${insp.vehicle?.registration_number ?? ''}`}
        actions={canManage && insp.status === 'NEEDS_REVIEW' && <Button icon={<CheckCircle2 className="h-4 w-4" />} onClick={() => setConfirm({ kind: 'review' })}>Mark reviewed</Button>} />

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2">
          <CardHeader title="Checklist" />
          <ul className="divide-y divide-line">
            {insp.items?.map((item) => (
              <li key={item.id} className="flex gap-3 px-5 py-3">
                <span className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg ${item.result === 'PASS' ? 'bg-success-soft text-success' : item.result === 'FAIL' ? 'bg-danger-soft text-danger' : 'bg-surface-sunken text-ink-faint'}`}>
                  {item.result === 'PASS' ? <Check className="h-4 w-4" /> : item.result === 'FAIL' ? <X className="h-4 w-4" /> : <Minus className="h-4 w-4" />}
                </span>
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-2 text-sm font-medium">{item.label}{item.is_critical && <ShieldAlert className="h-3.5 w-3.5 text-danger" aria-label="Critical" />}</div>
                  {item.comment && <p className="text-sm text-ink-muted">{item.comment}</p>}
                  {item.photos.length > 0 && <div className="mt-2 flex flex-wrap gap-2">{item.photos.map((p) => <ProtectedImage key={p.id} url={p.url} alt={item.label} className="h-20 w-28 rounded-lg border border-line" />)}</div>}
                </div>
              </li>
            ))}
          </ul>
        </Card>
        <div className="space-y-6">
          <Card>
            <CardHeader title="Details" />
            <CardBody className="py-1"><dl className="divide-y divide-line">
              <DetailRow label="Vehicle">{insp.vehicle ? <Link className="font-semibold hover:underline" to={`/app/vehicles/${insp.vehicle.id}`}>{insp.vehicle.registration_number}</Link> : '—'}</DetailRow>
              <DetailRow label="Trip">{insp.trip ? <Link className="hover:underline" to={`/app/trips/${insp.trip.id}`}>{insp.trip.reference}</Link> : '—'}</DetailRow>
              <DetailRow label="Performed by">{insp.performed_by?.name ?? '—'}</DetailRow>
              <DetailRow label="Date">{formatDateTime(insp.created_at)}</DetailRow>
              <DetailRow label="Odometer">{insp.odometer?.toLocaleString() ?? '—'}</DetailRow>
              {insp.notes && <DetailRow label="Notes">{insp.notes}</DetailRow>}
              {insp.reviewed_by && <DetailRow label="Reviewed">{insp.reviewed_by.name} · {formatDateTime(insp.reviewed_at)}{insp.review_notes && <span className="block text-ink-muted">{insp.review_notes}</span>}</DetailRow>}
            </dl></CardBody>
          </Card>
          {insp.issues && insp.issues.length > 0 && (
            <Card>
              <CardHeader title="Issues" />
              <ul className="divide-y divide-line">
                {insp.issues.map((x) => (
                  <li key={x.id} className="px-5 py-3 text-sm">
                    <div className="flex items-start gap-2">
                      <span className="flex-1 font-medium">{x.title}</span>
                      <Badge tone={x.severity === 'CRITICAL' ? 'danger' : 'warning'}>{humanize(x.severity.toLowerCase())}</Badge>
                    </div>
                    <div className="mt-1 flex items-center gap-2 text-xs text-ink-muted">
                      {x.status === 'RESOLVED' ? <span className="text-success">Resolved {formatDateTime(x.resolved_at)}{x.resolution_notes && ` — ${x.resolution_notes}`}</span> : <span className="text-warning">Open</span>}
                      {x.maintenance_request_id && <Link to={`/maintenance/requests/${x.maintenance_request_id}`} className="inline-flex items-center gap-1 text-accent hover:underline"><Wrench className="h-3 w-3" /> Maintenance</Link>}
                    </div>
                    {canManage && x.status === 'OPEN' && <Button className="mt-2" size="sm" variant="secondary" onClick={() => setConfirm({ kind: 'resolve', issueId: x.id })}>Resolve</Button>}
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </div>
      </div>

      {confirm && (
        <ConfirmDialog open onClose={() => { setConfirm(null); setErr(undefined); }} loading={action.isPending} error={err}
          title={confirm.kind === 'review' ? 'Mark inspection reviewed?' : 'Resolve this issue?'}
          description={confirm.kind === 'review' ? 'Confirms a manager has looked at the minor issues reported.' : 'Resolving critical issues lets the vehicle return to service. Usually this happens when the related maintenance is completed.'}
          confirmLabel={confirm.kind === 'review' ? 'Mark reviewed' : 'Resolve issue'}
          reason={{ label: confirm.kind === 'review' ? 'Review notes' : 'How was it resolved?', minLength: confirm.kind === 'review' ? 0 : 3 }}
          onConfirm={async (reason) => {
            try {
              await action.mutateAsync(confirm.kind === 'review' ? { action: 'review', notes: reason } : { action: 'resolve', issueId: confirm.issueId, reason });
              toast.success('Saved');
              setConfirm(null);
            } catch (e) {
              setErr(isApiError(e) ? e.message : 'Failed');
            }
          }} />
      )}
    </>
  );
}
