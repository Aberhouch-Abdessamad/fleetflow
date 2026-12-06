import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { AlertTriangle, Check, X } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { usePermission } from '@/auth/usePermission';
import { useFuelRecord, useReviewFuel } from '@/api/finance';
import { FileLink, ProtectedImage } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DetailRow } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDateTime, formatMoney, formatNumber, humanize } from '@/lib/utils';
import { PAYMENT_METHODS } from '@/types/models';
import { FUEL_TONES } from './FuelPage';

export default function FuelDetailPage() {
  const id = Number(useParams().id);
  const user = useCurrentUser();
  const { data: r, error, isLoading, refetch } = useFuelRecord(id);
  const canReview = usePermission('fuel.review');
  const review = useReviewFuel(id);
  const toast = useToast();
  const [decision, setDecision] = useState<'approve' | 'reject' | null>(null);
  const [err, setErr] = useState<string>();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !r) return <Card><CardSkeleton lines={8} /></Card>;
  const own = r.submitted_by?.id === user.id;

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Fuel', to: '/app/fuel' }, { label: r.reference }]}
        title={<span className="flex items-center gap-3">{r.reference} <DomainStatus status={r.status} tones={FUEL_TONES} /></span>}
        description={`${r.vehicle?.registration_number ?? ''} · ${formatDateTime(r.filled_at)}`}
        actions={canReview && r.status === 'PENDING' && (own
          ? <p className="text-sm text-ink-muted">You submitted this record; someone else must review it.</p>
          : <>
              <Button variant="danger-soft" icon={<X className="h-4 w-4" />} onClick={() => setDecision('reject')}>Reject</Button>
              <Button icon={<Check className="h-4 w-4" />} onClick={() => setDecision('approve')}>Approve</Button>
            </>)} />

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          {r.anomalies.length > 0 && (
            <Card className="border-warning/40">
              <CardBody>
                <h2 className="mb-2 flex items-center gap-2 font-semibold text-warning"><AlertTriangle className="h-4 w-4" /> Check before approving</h2>
                <ul className="list-disc space-y-1 pl-5 text-sm">{r.anomalies.map((a) => <li key={a.code}>{a.label}</li>)}</ul>
              </CardBody>
            </Card>
          )}
          <Card>
            <CardHeader title="Fill" />
            <CardBody className="grid gap-4 sm:grid-cols-4">
              <div><div className="text-xs text-ink-faint">Litres</div><div className="text-xl font-semibold">{formatNumber(r.quantity_l, 2)}</div></div>
              <div><div className="text-xs text-ink-faint">Price / L</div><div className="text-xl font-semibold">{formatMoney(r.unit_price, r.currency)}</div></div>
              <div><div className="text-xs text-ink-faint">Total</div><div className="text-xl font-semibold">{formatMoney(r.total_cost, r.currency)}</div></div>
              <div><div className="text-xs text-ink-faint">Consumption</div><div className="text-xl font-semibold">{r.consumption_l_100km !== null ? `${formatNumber(r.consumption_l_100km, 1)} L/100km` : '—'}</div></div>
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Receipts" />
            <CardBody>
              {!r.receipts?.length ? <p className="text-sm text-ink-faint">No receipt attached.</p> : (
                <div className="flex flex-wrap gap-3">
                  {r.receipts.map((f) => (f.is_image
                    ? <ProtectedImage key={f.id} url={f.url} alt={f.name} className="h-48 w-40 rounded-xl border border-line" />
                    : <FileLink key={f.id} url={f.url} className="text-sm font-semibold text-accent hover:underline">{f.name}</FileLink>))}
                </div>
              )}
            </CardBody>
          </Card>
        </div>
        <Card className="h-fit">
          <CardHeader title="Details" />
          <CardBody className="py-1"><dl className="divide-y divide-line">
            <DetailRow label="Vehicle">{r.vehicle ? <Link className="font-semibold hover:underline" to={`/app/vehicles/${r.vehicle.id}`}>{r.vehicle.registration_number}</Link> : '—'}</DetailRow>
            <DetailRow label="Driver">{r.driver?.full_name ?? '—'}</DetailRow>
            <DetailRow label="Trip">{r.trip ? <Link className="hover:underline" to={`/app/trips/${r.trip.id}`}>{r.trip.reference}</Link> : '—'}</DetailRow>
            <DetailRow label="Fuel type">{humanize(r.fuel_type.toLowerCase())}{r.vehicle && r.vehicle.fuel_type !== r.fuel_type && <span className="text-warning"> (vehicle: {humanize(r.vehicle.fuel_type.toLowerCase())})</span>}</DetailRow>
            <DetailRow label="Odometer">{formatNumber(r.odometer)} km</DetailRow>
            <DetailRow label="Full tank">{r.full_tank ? 'Yes' : 'No (partial)'}</DetailRow>
            <DetailRow label="Station">{r.station ?? '—'}</DetailRow>
            <DetailRow label="Payment">{PAYMENT_METHODS.find((p) => p.value === r.payment_method)?.label}</DetailRow>
            <DetailRow label="Submitted by">{r.submitted_by?.name ?? '—'} · {formatDateTime(r.created_at)}</DetailRow>
            {r.notes && <DetailRow label="Notes">{r.notes}</DetailRow>}
            {r.reviewed_by && <DetailRow label="Reviewed">{r.reviewed_by.name} · {formatDateTime(r.reviewed_at)}{r.review_notes && <span className="block text-ink-muted">{r.review_notes}</span>}</DetailRow>}
            {r.expense && <DetailRow label="Expense"><Link className="font-semibold text-accent hover:underline" to={`/app/expenses/${r.expense.id}`}>{r.expense.reference}</Link></DetailRow>}
          </dl></CardBody>
        </Card>
      </div>

      {decision && (
        <ConfirmDialog open onClose={() => { setDecision(null); setErr(undefined); }} loading={review.isPending} error={err} tone={decision === 'reject' ? 'danger' : 'primary'}
          title={decision === 'approve' ? `Approve ${r.reference}?` : `Reject ${r.reference}?`}
          description={decision === 'approve' ? `An approved fuel expense of ${formatMoney(r.total_cost, r.currency)} is booked and moves to payment.` : 'The submitter is notified with your reason.'}
          confirmLabel={decision === 'approve' ? 'Approve' : 'Reject'}
          reason={{ label: decision === 'approve' ? 'Notes' : 'Reason', minLength: decision === 'approve' ? 0 : 3 }}
          onConfirm={async (notes) => {
            try {
              await review.mutateAsync({ decision, ...(notes ? { notes } : {}) });
              toast.success(decision === 'approve' ? 'Approved' : 'Rejected');
              setDecision(null);
            } catch (e) {
              setErr(isApiError(e) ? e.message : 'Failed');
            }
          }} />
      )}
    </>
  );
}
