import { useEffect, useState } from 'react';
import { useParams } from 'react-router';
import { Ban, CheckCircle2, RotateCcw, XCircle } from 'lucide-react';
import { useLogoUrl } from '@/api/company';
import { useCompanyReview, usePlatformCompany } from '@/api/platform';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Avatar, DetailRow } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { countryName, formatDateTime } from '@/lib/utils';

type Action = 'approve' | 'reject' | 'suspend' | 'activate';

const ACTIONS: Record<Action, { title: string; confirm: string; tone: 'primary' | 'danger'; description: string; reason?: boolean; success: string }> = {
  approve: {
    title: 'Approve this company?',
    confirm: 'Approve company',
    tone: 'primary',
    description: 'The company becomes active, its administrator gets access, and default settings and vehicle categories are created.',
    success: 'Company approved',
  },
  reject: {
    title: 'Reject this registration?',
    confirm: 'Reject registration',
    tone: 'danger',
    description: 'This is final: a rejected registration cannot be approved later. The contact is notified with your reason.',
    reason: true,
    success: 'Registration rejected',
  },
  suspend: {
    title: 'Suspend this company?',
    confirm: 'Suspend company',
    tone: 'danger',
    description: 'All users of this company lose access immediately until it is reactivated.',
    reason: true,
    success: 'Company suspended',
  },
  activate: {
    title: 'Reactivate this company?',
    confirm: 'Reactivate',
    tone: 'primary',
    description: 'Users of this company regain access immediately.',
    success: 'Company reactivated',
  },
};

export default function CompanyDetailPage() {
  const id = Number(useParams().id);
  const { data: company, error, isLoading, refetch } = usePlatformCompany(id);
  const review = useCompanyReview(id);
  const logo = useLogoUrl(company?.has_logo ? `/platform/companies/${id}/logo` : null);
  const toast = useToast();
  const [action, setAction] = useState<Action | null>(null);
  const [actionError, setActionError] = useState<string>();

  useEffect(() => setActionError(undefined), [action]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !company) return <Card><CardSkeleton lines={8} /></Card>;

  const run = async (reason: string) => {
    if (!action) return;
    try {
      await review.mutateAsync({ action, ...(ACTIONS[action].reason ? { reason } : {}) });
      toast.success(ACTIONS[action].success);
      setAction(null);
    } catch (e) {
      setActionError(isApiError(e) ? (e.errors.reason?.[0] ?? e.message) : 'Action failed');
    }
  };

  const current = action ? ACTIONS[action] : null;

  return (
    <>
      <PageHeader
        breadcrumbs={[{ label: 'Platform', to: '/platform' }, { label: 'Companies', to: '/platform/companies' }, { label: company.name }]}
        title={
          <span className="flex items-center gap-3">
            <Avatar name={company.name} src={logo.data} size="md" className="bg-white object-contain p-0.5" />
            {company.name}
          </span>
        }
        description={`${company.legal_name} · Registration ${company.registration_number}`}
        actions={
          <>
            <StatusBadge status={company.status} />
            {company.status === 'PENDING' && (
              <>
                <Button variant="danger-soft" icon={<XCircle className="h-4 w-4" />} onClick={() => setAction('reject')}>
                  Reject
                </Button>
                <Button
                  icon={<CheckCircle2 className="h-4 w-4" />}
                  onClick={() => setAction('approve')}
                >
                  Approve
                </Button>
              </>
            )}
            {company.status === 'ACTIVE' && (
              <Button variant="danger-soft" icon={<Ban className="h-4 w-4" />} onClick={() => setAction('suspend')}>
                Suspend
              </Button>
            )}
            {company.status === 'SUSPENDED' && (
              <Button icon={<RotateCcw className="h-4 w-4" />} onClick={() => setAction('activate')}>
                Reactivate
              </Button>
            )}
          </>
        }
      />

      {company.status === 'PENDING' && (
        <div className="mb-6 flex items-start gap-3 rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 text-sm text-warning">
          <span className="mt-0.5 h-2 w-2 shrink-0 rounded-full bg-current" />
          This registration is waiting for a platform review decision.
        </div>
      )}

      <div className="grid gap-6 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader title="Registration details" />
          <CardBody className="py-1">
            <dl className="divide-y divide-line">
              <DetailRow label="Company email">
                <span className="inline-flex items-center gap-2">{company.email}</span>
              </DetailRow>
              <DetailRow label="Phone">{company.phone}</DetailRow>
              <DetailRow label="Address">
                {company.address}, {company.city}, {countryName(company.country)}
              </DetailRow>
              <DetailRow label="Contact person">
                {company.contact_person_name}
                {company.contact_person_phone && <span className="text-ink-muted"> · {company.contact_person_phone}</span>}
              </DetailRow>
              <DetailRow label="Users">{company.users_count ?? 0}</DetailRow>
              <DetailRow label="Branches">{company.branches_count ?? 0}</DetailRow>
            </dl>
          </CardBody>
        </Card>

        <Card>
          <CardHeader title="Review history" />
          <CardBody className="py-1">
            <dl className="divide-y divide-line">
              <DetailRow label="Submitted">{formatDateTime(company.submitted_at)}</DetailRow>
              <DetailRow label="Approved">{formatDateTime(company.approved_at)}</DetailRow>
              <DetailRow label="Last review">
                {formatDateTime(company.reviewed_at)}
                {company.reviewer && <span className="block text-xs text-ink-faint">by {company.reviewer.name}</span>}
              </DetailRow>
              {company.rejection_reason && <DetailRow label="Rejection reason">{company.rejection_reason}</DetailRow>}
              {company.suspension_reason && <DetailRow label="Suspension reason">{company.suspension_reason}</DetailRow>}
            </dl>
          </CardBody>
        </Card>
      </div>

      {current && (
        <ConfirmDialog
          open
          onClose={() => setAction(null)}
          onConfirm={run}
          title={current.title}
          description={current.description}
          confirmLabel={current.confirm}
          tone={current.tone}
          loading={review.isPending}
          error={actionError}
          {...(current.reason ? { reason: { label: 'Reason', minLength: 10, placeholder: 'Explain the decision…' } } : {})}
        />
      )}
    </>
  );
}
