import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { Ban, Banknote, Check, Paperclip, Pencil, RotateCcw, X } from 'lucide-react';
import { useExpense, useExpenseAction } from '@/api/finance';
import { ExpenseForm } from '@/components/domain/ExpenseForm';
import { FileLink, ProtectedImage } from '@/components/domain/Files';
import { HistoryTimeline } from '@/components/domain/HistoryTimeline';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input, Select } from '@/components/ui/Form';
import { DetailRow } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDate, formatDateTime, formatMoney } from '@/lib/utils';
import { PAYMENT_METHODS, type PaymentMethod } from '@/types/models';
import { EXPENSE_TONES } from './ExpensesPage';

type Dialog = 'approve' | 'reject' | 'void' | 'pay' | 'edit' | 'correct' | null;

export default function ExpenseDetailPage({ basePath = '/app/expenses' }: { basePath?: string }) {
  const id = Number(useParams().id);
  const navigate = useNavigate();
  const { data: e, error, isLoading, refetch } = useExpense(id);
  const action = useExpenseAction(id);
  const toast = useToast();
  const [dialog, setDialog] = useState<Dialog>(null);
  const [err, setErr] = useState<string>();
  const [pay, setPay] = useState<{ ref: string; method: string }>({ ref: '', method: '' });

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !e) return <Card><CardSkeleton lines={8} /></Card>;
  const can = e.can;

  const run = async (a: Parameters<typeof action.mutateAsync>[0], msg: string) => {
    setErr(undefined);
    try {
      await action.mutateAsync(a);
      toast.success(msg);
      setDialog(null);
    } catch (x) {
      setErr(isApiError(x) ? x.message : 'Failed');
    }
  };

  const addReceipts = (files: FileList | null) => {
    if (!files?.length) return;
    const form = new FormData();
    Array.from(files).slice(0, 6).forEach((f) => form.append('receipts[]', f));
    action.mutate({ action: 'receipts', form }, { onSuccess: () => toast.success('Receipt added'), onError: (x) => toast.apiError(x) });
  };

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Expenses', to: basePath }, { label: e.reference }]}
        title={<span className="flex items-center gap-3">{e.reference} <DomainStatus status={e.status} tones={EXPENSE_TONES} /></span>}
        description={`${e.category?.name ?? ''} · ${formatDate(e.expense_date)}`}
        actions={<>
          {can?.update && <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setDialog('edit')}>Edit</Button>}
          {can?.void && ['PENDING', 'APPROVED', 'PAID'].includes(e.status) && <Button variant="ghost" icon={<Ban className="h-4 w-4" />} onClick={() => setDialog('void')}>{e.status === 'PENDING' ? 'Withdraw' : 'Void'}</Button>}
          {can?.correct && ['APPROVED', 'PAID'].includes(e.status) && <Button variant="secondary" icon={<RotateCcw className="h-4 w-4" />} onClick={() => setDialog('correct')}>Correct</Button>}
          {can?.approve && e.status === 'PENDING' && <>
            <Button variant="danger-soft" icon={<X className="h-4 w-4" />} onClick={() => setDialog('reject')}>Reject</Button>
            <Button icon={<Check className="h-4 w-4" />} onClick={() => setDialog('approve')}>Approve</Button>
          </>}
          {can?.pay && e.status === 'APPROVED' && <Button icon={<Banknote className="h-4 w-4" />} onClick={() => { setPay({ ref: '', method: e.payment_method ?? '' }); setDialog('pay'); }}>Mark paid</Button>}
        </>} />

      {e.status === 'PENDING' && e.submitted_by && !can?.approve && can?.update === false && (
        <p className="mb-4 text-sm text-ink-muted">Waiting for approval.</p>
      )}

      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6 xl:col-span-2">
          <Card>
            <CardBody className="flex flex-wrap items-end gap-6">
              <div><div className="text-xs text-ink-faint">Amount</div><div className={`text-3xl font-semibold ${e.status === 'VOIDED' ? 'text-ink-faint line-through' : ''}`}>{formatMoney(e.amount, e.currency)}</div></div>
              <p className="min-w-0 flex-1 text-sm">{e.description}</p>
            </CardBody>
          </Card>
          {(e.correction_of || e.corrected_by || e.void_reason || e.rejection_reason) && (
            <Card><CardBody className="space-y-1 text-sm">
              {e.correction_of && <p>Corrects <Link className="font-semibold text-accent hover:underline" to={`${basePath}/${e.correction_of.id}`}>{e.correction_of.reference}</Link>.</p>}
              {e.corrected_by && <p>Replaced by <Link className="font-semibold text-accent hover:underline" to={`${basePath}/${e.corrected_by.id}`}>{e.corrected_by.reference}</Link>.</p>}
              {e.rejection_reason && <p><span className="font-semibold text-danger">Rejected:</span> {e.rejection_reason}</p>}
              {e.void_reason && <p><span className="font-semibold">Voided by {e.voided_by?.name}:</span> {e.void_reason}</p>}
            </CardBody></Card>
          )}
          <Card>
            <CardHeader title="Receipts" actions={can?.update && (
              <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-1.5 text-sm font-medium hover:bg-surface-muted">
                <Paperclip className="h-4 w-4" /> Add
                <input type="file" accept="image/*,application/pdf" multiple className="sr-only" onChange={(x) => addReceipts(x.target.files)} />
              </label>
            )} />
            <CardBody>
              {!e.receipts?.length ? <p className="text-sm text-ink-faint">No receipts attached.</p> : (
                <div className="flex flex-wrap gap-3">
                  {e.receipts.map((f) => (f.is_image
                    ? <ProtectedImage key={f.id} url={f.url} alt={f.name} className="h-44 w-36 rounded-xl border border-line" />
                    : <FileLink key={f.id} url={f.url} className="text-sm font-semibold text-accent hover:underline">{f.name}</FileLink>))}
                </div>
              )}
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Approval trail" />
            <CardBody><HistoryTimeline entries={(e.history ?? []).map((h) => ({ id: h.id, from: h.from, to: h.to, note: h.notes, user: h.user, created_at: h.at }))} /></CardBody>
          </Card>
        </div>
        <Card className="h-fit">
          <CardHeader title="Details" />
          <CardBody className="py-1"><dl className="divide-y divide-line">
            <DetailRow label="Category">{e.category?.name ?? '—'}</DetailRow>
            <DetailRow label="Vehicle">{e.vehicle ? <Link className="font-semibold hover:underline" to={`/app/vehicles/${e.vehicle.id}`}>{e.vehicle.registration_number}</Link> : '—'}</DetailRow>
            <DetailRow label="Driver">{e.driver?.full_name ?? '—'}</DetailRow>
            {e.trip && <DetailRow label="Trip"><Link className="hover:underline" to={`/app/trips/${e.trip.id}`}>{e.trip.reference}</Link></DetailRow>}
            {e.fuel_record && <DetailRow label="Source"><Link className="text-accent hover:underline" to={`/app/fuel/${e.fuel_record.id}`}>Fuel record {e.fuel_record.reference}</Link></DetailRow>}
            {e.maintenance_record_id && <DetailRow label="Source">Maintenance record #{e.maintenance_record_id}</DetailRow>}
            <DetailRow label="Vendor">{e.vendor ?? '—'}</DetailRow>
            <DetailRow label="Invoice">{e.invoice_number ?? '—'}</DetailRow>
            <DetailRow label="Payment">{PAYMENT_METHODS.find((p) => p.value === e.payment_method)?.label ?? '—'}</DetailRow>
            <DetailRow label="Submitted by">{e.submitted_by?.name ?? '—'} · {formatDateTime(e.created_at)}</DetailRow>
            {e.approved_by && <DetailRow label="Approved by">{e.approved_by.name} · {formatDateTime(e.approved_at)}</DetailRow>}
            {e.paid_by && <DetailRow label="Paid">{e.paid_by.name} · {formatDateTime(e.paid_at)}{e.payment_reference && <span className="block text-ink-muted">Ref. {e.payment_reference}</span>}</DetailRow>}
          </dl></CardBody>
        </Card>
      </div>

      {(dialog === 'approve' || dialog === 'reject' || dialog === 'void') && (
        <ConfirmDialog open onClose={() => { setDialog(null); setErr(undefined); }} loading={action.isPending} error={err}
          tone={dialog === 'approve' ? 'primary' : 'danger'}
          title={dialog === 'approve' ? `Approve ${e.reference}?` : dialog === 'reject' ? `Reject ${e.reference}?` : e.status === 'PENDING' ? `Withdraw ${e.reference}?` : `Void ${e.reference}?`}
          description={dialog === 'void' && e.status !== 'PENDING' ? 'Voiding keeps the record for audit but removes it from spend. Use "Correct" if a replacement is needed.' : dialog === 'approve' ? `${formatMoney(e.amount, e.currency)} moves to payment.` : undefined}
          confirmLabel={dialog === 'approve' ? 'Approve' : dialog === 'reject' ? 'Reject' : 'Confirm'}
          reason={{ label: dialog === 'approve' ? 'Notes' : 'Reason', minLength: dialog === 'approve' ? 0 : 3 }}
          onConfirm={(reason) => run(
            dialog === 'approve' ? { action: 'approve', ...(reason ? { notes: reason } : {}) } : dialog === 'reject' ? { action: 'reject', reason } : { action: 'void', reason },
            dialog === 'approve' ? 'Approved' : dialog === 'reject' ? 'Rejected' : 'Voided',
          )} />
      )}
      {dialog === 'pay' && (
        <Modal open onClose={() => setDialog(null)} locked={action.isPending} title={`Pay ${e.reference}`} description={formatMoney(e.amount, e.currency)}
          footer={<><Button variant="secondary" onClick={() => setDialog(null)}>Cancel</Button><Button loading={action.isPending} onClick={() => void run({ action: 'pay', ...(pay.ref ? { payment_reference: pay.ref } : {}), ...(pay.method ? { payment_method: pay.method as PaymentMethod } : {}) }, 'Marked as paid')}>Mark paid</Button></>}>
          <div className="space-y-4">
            <Select label="Payment method" placeholder="Unchanged" value={pay.method} onChange={(x) => setPay({ ...pay, method: x.target.value })} options={PAYMENT_METHODS} />
            <Input label="Payment reference" value={pay.ref} onChange={(x) => setPay({ ...pay, ref: x.target.value })} />
            {err && <p className="text-sm text-danger">{err}</p>}
          </div>
        </Modal>
      )}
      {dialog === 'edit' && <ExpenseForm mode="edit" expense={e} onClose={() => setDialog(null)} />}
      {dialog === 'correct' && <ExpenseForm mode="correct" expense={e} onClose={() => setDialog(null)} onSaved={(n) => navigate(`${basePath}/${n.id}`)} />}
    </>
  );
}
