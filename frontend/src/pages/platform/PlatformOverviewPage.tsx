import { Link } from 'react-router';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { ArrowRight, Building2, Clock, Users } from 'lucide-react';
import { usePlatformCompanies, usePlatformStats } from '@/api/platform';
import { StatusBadge } from '@/components/ui/Badge';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { CardSkeleton, Skeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { timeAgo } from '@/lib/utils';

export default function PlatformOverviewPage() {
  const stats = usePlatformStats();
  const queue = usePlatformCompanies({ status: 'PENDING', sort: 'submitted_at', per_page: 5 });

  if (stats.error) return <ErrorState error={stats.error} onRetry={() => void stats.refetch()} />;
  const s = stats.data;

  const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString(undefined, { month: 'short' });

  return (
    <>
      <PageHeader title="Platform overview" description="Tenants, registrations and platform-wide activity." />

      <div className="grid gap-4 sm:grid-cols-3">
        {s ? (
          <>
            <StatCard tone="brand" label="Active companies" value={s.companies.by_status.ACTIVE} hint={`${s.companies.total} registered in total`} icon={<Building2 className="h-5 w-5" />} />
            <StatCard label="Awaiting review" value={s.companies.awaiting_review} hint="Ready for a decision" icon={<Clock className="h-5 w-5" />} />
            <StatCard label="Company users" value={s.users.active} hint={`${s.users.active_last_30_days} signed in during the last 30 days`} icon={<Users className="h-5 w-5" />} />
          </>
        ) : (
          Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-[132px] rounded-[var(--radius-card)]" />)
        )}
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-5">
        <Card className="xl:col-span-3">
          <CardHeader title="New registrations" description="Companies registered per month, last 6 months" />
          <CardBody className="h-72">
            {s ? (
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={s.registrations_by_month} margin={{ left: -20, right: 8, top: 8 }}>
                  <CartesianGrid vertical={false} stroke="var(--line)" />
                  <XAxis dataKey="month" tickFormatter={monthLabel} tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} />
                  <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} />
                  <Tooltip
                    cursor={{ fill: 'var(--surface-sunken)' }}
                    labelFormatter={(m) => monthLabel(String(m))}
                    contentStyle={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 12, fontSize: 13 }}
                  />
                  <Bar dataKey="total" name="Registrations" fill="var(--accent)" radius={[6, 6, 0, 0]} maxBarSize={44} />
                </BarChart>
              </ResponsiveContainer>
            ) : (
              <Skeleton className="h-full w-full" />
            )}
          </CardBody>
        </Card>

        <Card className="xl:col-span-2">
          <CardHeader
            title="Review queue"
            description="Oldest registrations first"
            actions={
              <Link to="/platform/approvals" className="inline-flex items-center gap-1 text-[13px] font-semibold text-accent hover:underline">
                View all <ArrowRight className="h-3.5 w-3.5" />
              </Link>
            }
          />
          {queue.isLoading ? (
            <CardSkeleton />
          ) : queue.data && queue.data.data.length > 0 ? (
            <ul className="divide-y divide-line">
              {queue.data.data.map((c) => (
                <li key={c.id}>
                  <Link to={`/platform/companies/${c.id}`} className="flex items-center gap-3 px-5 py-3.5 hover:bg-surface-muted">
                    <div className="min-w-0 flex-1">
                      <div className="truncate text-sm font-semibold">{c.name}</div>
                      <div className="text-xs text-ink-faint">Submitted {timeAgo(c.submitted_at)}</div>
                    </div>
                    <StatusBadge status={c.status} />
                  </Link>
                </li>
              ))}
            </ul>
          ) : (
            <EmptyState title="Queue is clear" description="No registrations are waiting for review." />
          )}
        </Card>
      </div>
    </>
  );
}
