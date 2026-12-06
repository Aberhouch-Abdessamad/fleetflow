import { useParams } from 'react-router';
import { CheckCircle2, Circle, PackageSearch } from 'lucide-react';
import { usePublicTracking } from '@/api/operations';
import { Logo } from '@/components/ui/Logo';
import { Spinner } from '@/components/ui/Spinner';
import { formatDate, formatDateTime } from '@/lib/utils';

/** Public, unauthenticated order tracking (limited information). */
export default function PublicTrackingPage() {
  const token = useParams().token ?? '';
  const { data, isLoading, isError } = usePublicTracking(token);

  return (
    <div className="min-h-dvh bg-canvas">
      <header className="border-b border-line bg-surface"><div className="mx-auto flex h-16 max-w-xl items-center px-5"><Logo /></div></header>
      <main className="mx-auto max-w-xl px-5 py-10">
        {isLoading ? <div className="flex justify-center py-20"><Spinner className="h-6 w-6" /></div> : isError || !data ? (
          <div className="py-16 text-center">
            <PackageSearch className="mx-auto h-12 w-12 text-ink-faint" />
            <h1 className="mt-4 text-xl font-semibold">Tracking link not found</h1>
            <p className="mt-2 text-sm text-ink-muted">Check the link in your email, or contact the sender.</p>
          </div>
        ) : (
          <>
            <p className="text-xs text-ink-muted">{data.company}</p>
            <h1 className="mt-1 text-2xl font-semibold">Order {data.reference}</h1>
            <div className="mt-6 rounded-xl border border-line bg-surface p-6 shadow-card">
              <div className="text-sm text-ink-muted">Status</div>
              <div className="mt-1 text-2xl font-semibold text-brand">{data.status_label}</div>
              {data.delivered_at ? <div className="mt-2 text-sm text-ink-muted">Delivered {formatDateTime(data.delivered_at)}</div>
                : data.estimated_arrival ? <div className="mt-2 text-sm text-ink-muted">Estimated arrival {formatDateTime(data.estimated_arrival)}</div>
                : data.requested_delivery_date ? <div className="mt-2 text-sm text-ink-muted">Requested for {formatDate(data.requested_delivery_date)}</div> : null}
              {data.delivery_city && <div className="mt-1 text-sm text-ink-muted">Destination: {data.delivery_city}</div>}
            </div>
            <ol className="mt-8 space-y-4">
              {data.timeline.map((t, i) => (
                <li key={`${t.label}-${i}`} className="flex items-start gap-3">
                  {i === data.timeline.length - 1 ? <CheckCircle2 className="h-5 w-5 text-success" /> : <Circle className="h-5 w-5 text-line-strong" />}
                  <div><div className="font-semibold">{t.label}</div><div className="text-xs text-ink-faint">{formatDateTime(t.at)}</div></div>
                </li>
              ))}
            </ol>
          </>
        )}
      </main>
    </div>
  );
}
