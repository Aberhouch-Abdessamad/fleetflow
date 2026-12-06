import { useMemo, useState } from 'react';
import { AlertTriangle, CheckCircle2, History, Upload, XCircle } from 'lucide-react';
import { useOwnerDocuments, useReviewVersion, useUploadDocument, type OwnerKind } from '@/api/fleet';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input, Select } from '@/components/ui/Form';
import { Modal } from '@/components/ui/Modal';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { formatDate, formatDateTime } from '@/lib/utils';
import type { DocumentTypeOption, DocumentVersion, FleetDocument } from '@/types/models';
import { FileLink, formatBytes } from './Files';
import { DomainStatus } from './StatusBadges';

interface Props {
  owner: OwnerKind;
  ownerId: number;
  types: DocumentTypeOption[];
  canManage: boolean;
}

function UploadModal({ owner, ownerId, types, preset, onClose }: { owner: OwnerKind; ownerId: number; types: DocumentTypeOption[]; preset?: FleetDocument | undefined; onClose: () => void }) {
  const upload = useUploadDocument(owner, ownerId);
  const toast = useToast();
  const [type, setType] = useState(preset?.type ?? '');
  const [title, setTitle] = useState(preset?.title ?? '');
  const [number, setNumber] = useState(preset?.number ?? '');
  const [issue, setIssue] = useState('');
  const [expiry, setExpiry] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const selected = types.find((t) => t.value === type);

  const submit = async () => {
    const form = new FormData();
    form.append('type', type);
    if (preset) form.append('document_id', String(preset.id));
    if (title) form.append('title', title);
    if (number) form.append('number', number);
    if (issue) form.append('issue_date', issue);
    if (expiry) form.append('expiry_date', expiry);
    if (file) form.append('file', file);
    try {
      await upload.mutateAsync(form);
      toast.success(preset ? 'New version uploaded' : 'Document uploaded', 'It will count once a manager verifies it.');
      onClose();
    } catch (e) {
      if (isApiError(e)) setErrors(e.errors);
      toast.apiError(e);
    }
  };

  return (
    <Modal
      open
      onClose={onClose}
      locked={upload.isPending}
      title={preset ? `Renew ${preset.type_label}` : 'Upload document'}
      description="PDF or image, up to 10 MB. Files are stored privately."
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={upload.isPending}>Cancel</Button>
          <Button onClick={() => void submit()} loading={upload.isPending} disabled={!type || !file}>Upload</Button>
        </>
      }
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <Select
          containerClassName="sm:col-span-2"
          label="Document type"
          required
          disabled={Boolean(preset)}
          placeholder="Select…"
          options={types.map((t) => ({ value: t.value, label: `${t.label}${t.mandatory ? ' (mandatory)' : ''}` }))}
          value={type}
          onChange={(e) => setType(e.target.value)}
          error={errors.type?.[0]}
        />
        {type === 'OTHER' && <Input containerClassName="sm:col-span-2" label="Title" required value={title} onChange={(e) => setTitle(e.target.value)} error={errors.title?.[0]} />}
        <Input containerClassName="sm:col-span-2" label="Document number" value={number} onChange={(e) => setNumber(e.target.value)} error={errors.number?.[0]} />
        <Input label="Issue date" type="date" value={issue} onChange={(e) => setIssue(e.target.value)} error={errors.issue_date?.[0]} />
        <Input label="Expiry date" type="date" required={selected?.requires_expiry} value={expiry} onChange={(e) => setExpiry(e.target.value)} error={errors.expiry_date?.[0]} />
        <div className="sm:col-span-2">
          <label className="text-[13px] font-semibold text-ink">
            File <span className="text-danger">*</span>
          </label>
          <input
            type="file"
            accept="application/pdf,image/png,image/jpeg,image/webp"
            onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            className="mt-1.5 block w-full rounded-xl border border-dashed border-line-strong bg-surface p-3 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand"
          />
          {errors.file?.[0] && <p className="mt-1 text-xs text-danger">{errors.file[0]}</p>}
        </div>
      </div>
    </Modal>
  );
}

function VersionRow({ v }: { v: DocumentVersion }) {
  return (
    <li className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
      <span className="w-10 font-semibold tabular">v{v.version}</span>
      <DomainStatus status={v.status} />
      <FileLink url={v.file.url}>{v.file.name}</FileLink>
      <span className="text-xs text-ink-faint">{formatBytes(v.file.size)}</span>
      <span className="ml-auto text-xs text-ink-muted">
        {v.expiry_date ? `Expires ${formatDate(v.expiry_date)} · ` : ''}uploaded {formatDateTime(v.created_at)} by {v.uploaded_by?.name ?? '—'}
      </span>
      {v.rejection_reason && <span className="w-full pl-13 text-xs text-danger">Rejected: {v.rejection_reason}</span>}
    </li>
  );
}

export function DocumentsPanel({ owner, ownerId, types, canManage }: Props) {
  const { data, error, isLoading, refetch } = useOwnerDocuments(owner, ownerId);
  const review = useReviewVersion(owner);
  const toast = useToast();
  const [uploading, setUploading] = useState<{ preset?: FleetDocument } | null>(null);
  const [history, setHistory] = useState<FleetDocument | null>(null);
  const [rejecting, setRejecting] = useState<DocumentVersion | null>(null);
  const [rejectError, setRejectError] = useState<string>();

  const missingMandatory = useMemo(
    () => types.filter((t) => t.mandatory && !data?.some((d) => d.type === t.value)),
    [types, data],
  );

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;

  const verify = async (v: DocumentVersion) => {
    try {
      await review.mutateAsync({ versionId: v.id, action: 'verify' });
      toast.success('Document verified');
    } catch (e) {
      toast.apiError(e);
    }
  };

  return (
    <Card>
      <CardHeader
        title="Documents"
        description="Mandatory documents must be verified and in date before the record can be activated or assigned."
        actions={canManage && <Button size="sm" icon={<Upload className="h-4 w-4" />} onClick={() => setUploading({})}>Upload</Button>}
      />
      {isLoading || !data ? (
        <CardSkeleton />
      ) : (
        <>
          {missingMandatory.length > 0 && (
            <div className="flex flex-wrap items-center gap-2 border-b border-line bg-warning-soft/60 px-5 py-3 text-sm text-warning">
              <AlertTriangle className="h-4 w-4" /> Missing mandatory:
              {missingMandatory.map((t) => (
                <Badge key={t.value} tone="warning">{t.label}</Badge>
              ))}
            </div>
          )}
          {data.length === 0 ? (
            <EmptyState title="No documents yet" description="Upload registration, insurance, licences and other documents." />
          ) : (
            <ul className="divide-y divide-line">
              {data.map((d) => (
                <li key={d.id} className="px-5 py-4">
                  <div className="flex flex-wrap items-center gap-3">
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-2">
                        <span className="font-semibold">{d.title ?? d.type_label}</span>
                        {d.is_mandatory && <Badge tone="brand">Mandatory</Badge>}
                      </div>
                      <div className="mt-0.5 text-xs text-ink-muted">
                        {d.number && <>No. {d.number} · </>}
                        {d.expiry_date ? (
                          <>
                            Expires {formatDate(d.expiry_date)}
                            {d.days_until_expiry !== null && (
                              <span className={d.days_until_expiry < 0 ? 'text-danger' : d.days_until_expiry <= 30 ? 'text-warning' : ''}>
                                {' '}({d.days_until_expiry < 0 ? `${-d.days_until_expiry} days ago` : `in ${d.days_until_expiry} days`})
                              </span>
                            )}
                          </>
                        ) : (
                          'No expiry'
                        )}
                      </div>
                    </div>
                    <DomainStatus status={d.status} />
                    {d.current_version && <FileLink url={d.current_version.file.url} className="text-sm">View</FileLink>}
                    <Button variant="ghost" size="sm" icon={<History className="h-4 w-4" />} onClick={() => setHistory(d)}>History</Button>
                    {canManage && (
                      <Button variant="secondary" size="sm" icon={<Upload className="h-4 w-4" />} onClick={() => setUploading({ preset: d })}>
                        {d.current_version ? 'Renew' : 'New version'}
                      </Button>
                    )}
                  </div>
                  {d.pending_version && (
                    <div className="mt-3 flex flex-wrap items-center gap-3 rounded-xl border border-info/25 bg-info-soft px-4 py-2.5 text-sm">
                      <span className="font-medium text-info">Version {d.pending_version.version} awaiting verification</span>
                      <FileLink url={d.pending_version.file.url}>{d.pending_version.file.name}</FileLink>
                      {d.pending_version.expiry_date && <span className="text-xs text-ink-muted">expires {formatDate(d.pending_version.expiry_date)}</span>}
                      {canManage && (
                        <span className="ml-auto flex gap-2">
                          <Button size="sm" variant="danger-soft" icon={<XCircle className="h-4 w-4" />} onClick={() => setRejecting(d.pending_version ?? null)}>Reject</Button>
                          <Button size="sm" icon={<CheckCircle2 className="h-4 w-4" />} loading={review.isPending} onClick={() => d.pending_version && void verify(d.pending_version)}>Verify</Button>
                        </span>
                      )}
                    </div>
                  )}
                </li>
              ))}
            </ul>
          )}
        </>
      )}

      {uploading && <UploadModal owner={owner} ownerId={ownerId} types={types} preset={uploading.preset} onClose={() => setUploading(null)} />}

      <Modal open={history !== null} onClose={() => setHistory(null)} title={`${history?.title ?? history?.type_label ?? ''} — versions`} size="lg">
        <ul className="divide-y divide-line">{history?.versions?.map((v) => <VersionRow key={v.id} v={v} />)}</ul>
      </Modal>

      <ConfirmDialog
        open={rejecting !== null}
        onClose={() => {
          setRejecting(null);
          setRejectError(undefined);
        }}
        title="Reject this version?"
        description="The uploader will need to provide a corrected document."
        confirmLabel="Reject version"
        tone="danger"
        reason={{ label: 'Reason', minLength: 3, placeholder: 'e.g. Scan is unreadable' }}
        loading={review.isPending}
        error={rejectError}
        onConfirm={async (reason) => {
          if (!rejecting) return;
          try {
            await review.mutateAsync({ versionId: rejecting.id, action: 'reject', reason });
            toast.success('Version rejected');
            setRejecting(null);
          } catch (e) {
            setRejectError(isApiError(e) ? e.message : 'Failed');
          }
        }}
      />
    </Card>
  );
}
