import { ClipboardCheck } from 'lucide-react';
import { useMyInspections } from '@/api/execution';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Card } from '@/components/ui/Card';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { formatDateTime, humanize } from '@/lib/utils';

export default function DriverInspectionsPage() {
  const { data, isLoading } = useMyInspections();
  return (
    <div className="space-y-4">
      <h1 className="text-xl font-semibold">My inspections</h1>
      <p className="text-sm text-ink-muted">Pre- and post-trip checks are started from the trip screen.</p>
      {isLoading ? <Card><CardSkeleton /></Card> : !data?.data.length ? <Card><EmptyState icon={<ClipboardCheck className="h-5 w-5" />} title="No inspections yet" /></Card> : (
        <ul className="space-y-2">
          {data.data.map((i) => (
            <li key={i.id} className="rounded-xl border border-line bg-surface p-4">
              <div className="flex items-center justify-between gap-2"><span className="font-semibold">{i.reference}</span><DomainStatus status={i.status} tones={{ PASSED: 'success', NEEDS_REVIEW: 'warning', FAILED: 'danger', REVIEWED: 'info' }} /></div>
              <div className="mt-1 text-sm text-ink-muted">{humanize(i.type.toLowerCase())} · {i.vehicle?.registration_number}{i.trip && ` · ${i.trip.reference}`}</div>
              <div className="text-xs text-ink-faint">{formatDateTime(i.created_at)} · {i.failed_count ?? 0} failed item(s)</div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
