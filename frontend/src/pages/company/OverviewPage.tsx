import { Link } from 'react-router';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { AlertTriangle, BellRing, Building2, CheckCircle2, Circle, FileWarning, GitBranch, IdCard, Package, Receipt, Route, Tags, Truck, Users, Wrench } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { useCompanyOverview } from '@/api/company';
import { Badge } from '@/components/ui/Badge';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { CardSkeleton, Skeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { cn, formatDate, formatMoney, humanize, timeAgo } from '@/lib/utils';
import type { CompanyOverview } from '@/types/models';

const CHECKLIST_LINKS: Record<string, string> = {
  profile: '/app/company',
  branches: '/app/company/branches',
  settings: '/app/settings',
  team: '/app/users',
};

export default function OverviewPage() {
  const user = useCurrentUser();
  const { data, error, isLoading, refetch } = useCompanyOverview();

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;

  const done = data?.setup_checklist.filter((c) => c.done).length ?? 0;
  const total = data?.setup_checklist.length ?? 0;
  const firstName = user.name.split(' ')[0];

  return (
    <>
      <PageHeader title={`Good to see you, ${firstName}`} description={`Here's where ${user.company?.name ?? 'your company'} stands today.`} />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {isLoading || !data ? (
          Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-[132px] rounded-[var(--radius-card)]" />)
        ) : (
          <KpiCards data={data} />
        )}
      </div>

      {data && <Operations data={data} />}

      <div className="mt-6 grid gap-6 xl:grid-cols-5">
        <Card className={cn('xl:col-span-2', done === total && total > 0 && 'hidden')}>
          <CardHeader
            title="Company setup"
            description="Finish these steps before adding vehicles and drivers."
            actions={data && <Badge tone={done === total ? 'success' : 'accent'}>{done}/{total} done</Badge>}
          />
          {isLoading || !data ? (
            <CardSkeleton />
          ) : (
            <CardBody className="space-y-1 py-3">
              <div className="mb-3 h-1.5 overflow-hidden rounded-full bg-surface-sunken" role="progressbar" aria-valuenow={done} aria-valuemin={0} aria-valuemax={total}>
                <div className="h-full rounded-full bg-accent transition-all" style={{ width: `${total ? (done / total) * 100 : 0}%` }} />
              </div>
              {data.setup_checklist.map((item) => (
                <Link
                  key={item.key}
                  to={CHECKLIST_LINKS[item.key] ?? '/app'}
                  className="flex items-center gap-3 rounded-lg px-2 py-2.5 hover:bg-surface-muted"
                >
                  {item.done ? <CheckCircle2 className="h-5 w-5 text-success" /> : <Circle className="h-5 w-5 text-line-strong" />}
                  <span className={cn('text-sm', item.done ? 'text-ink-muted line-through' : 'font-medium text-ink')}>{item.label}</span>
                </Link>
              ))}
            </CardBody>
          )}
        </Card>

        <Card className="xl:col-span-3">
          <CardHeader title="Recent activity" description="Latest changes made in your company" />
          {isLoading || !data ? (
            <CardSkeleton lines={6} />
          ) : !data.recent_activity ? (
            <EmptyState title="Activity is restricted" description="You need audit log access to see recent activity." />
          ) : data.recent_activity.length === 0 ? (
            <EmptyState title="No activity yet" />
          ) : (
            <ul className="divide-y divide-line">
              {data.recent_activity.map((log) => (
                <li key={log.id} className="flex items-center gap-3 px-5 py-3">
                  <span className="h-2 w-2 shrink-0 rounded-full bg-accent" aria-hidden />
                  <div className="min-w-0 flex-1">
                    <div className="truncate text-sm">
                      <span className="font-semibold">{log.user?.name ?? 'System'}</span>{' '}
                      <span className="text-ink-muted">{log.action.replace(/[._]/g, ' ')}</span>
                    </div>
                  </div>
                  <span className="shrink-0 text-xs text-ink-faint">{timeAgo(log.created_at)}</span>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </>
  );
}

const sum = (r?: Record<string, number>) => Object.values(r ?? {}).reduce((a, b) => a + b, 0);

function KpiCards({ data }: { data: CompanyOverview }) {
  const cards = [];
  if (data.vehicles) {
    const total = sum(data.vehicles);
    const working = (data.vehicles.ON_TRIP ?? 0) + (data.vehicles.ASSIGNED ?? 0);
    cards.push(<StatCard key="v" tone="brand" label="Vehicles in use" value={`${working}/${total}`} hint={`${data.vehicles.AVAILABLE ?? 0} available · ${(data.vehicles.MAINTENANCE ?? 0) + (data.vehicles.OUT_OF_SERVICE ?? 0)} off the road`} icon={<Truck className="h-5 w-5" />} />);
  }
  if (data.trips) {
    cards.push(<StatCard key="t" label="Trips today" value={data.trips.today} hint={`${data.trips.running} running · ${data.trips.delayed} delayed`} icon={<Route className="h-5 w-5" />} />);
    cards.push(<StatCard key="o" label="On-time rate (30 d)" value={data.trips.on_time_rate_30d !== null ? `${data.trips.on_time_rate_30d}%` : '—'} hint={`${data.trips.completed_today} completed today`} icon={<CheckCircle2 className="h-5 w-5" />} />);
  }
  if (data.drivers) {
    cards.push(<StatCard key="d" label="Drivers on duty" value={data.drivers.ON_DUTY ?? 0} hint={`${data.drivers.AVAILABLE ?? 0} available · ${sum(data.drivers)} total`} icon={<IdCard className="h-5 w-5" />} />);
  }
  if (data.finance) {
    cards.push(<StatCard key="f" label="Spend this month" value={formatMoney(data.finance.spend_month, data.finance.currency)} hint={`Fuel ${formatMoney(data.finance.fuel_month, data.finance.currency)}`} icon={<Receipt className="h-5 w-5" />} />);
  }
  if (cards.length < 4) {
    cards.push(<StatCard key="u" label="Active users" value={data.users.active} hint={`${data.users.total} accounts in total`} icon={<Users className="h-5 w-5" />} />);
    cards.push(<StatCard key="b" label="Branches" value={data.branches.active} hint={`${data.branches.total} configured`} icon={<Building2 className="h-5 w-5" />} />);
    cards.push(<StatCard key="dep" label="Departments" value={data.departments} icon={<GitBranch className="h-5 w-5" />} />);
    cards.push(<StatCard key="c" label="Vehicle categories" value={data.vehicle_categories} icon={<Tags className="h-5 w-5" />} />);
  }
  return <>{cards.slice(0, 4)}</>;
}

function Attention({ data }: { data: CompanyOverview }) {
  const items = [
    data.trips && data.trips.unassigned > 0 && { to: '/app/dispatch', icon: Route, label: `${data.trips.unassigned} scheduled trip(s) without a driver`, tone: 'text-warning' },
    data.trips && data.trips.delayed > 0 && { to: '/app/trips?status=DELAYED', icon: AlertTriangle, label: `${data.trips.delayed} delayed trip(s)`, tone: 'text-danger' },
    data.orders && data.orders.pending > 0 && { to: '/app/orders?status=PENDING', icon: Package, label: `${data.orders.pending} order(s) awaiting confirmation`, tone: 'text-ink-faint' },
    data.orders && data.orders.failed > 0 && { to: '/app/orders?status=FAILED', icon: Package, label: `${data.orders.failed} failed deliver${data.orders.failed === 1 ? 'y' : 'ies'} to resolve`, tone: 'text-danger' },
    data.incidents_open && { to: '/app/incidents?status=OPEN', icon: AlertTriangle, label: `${data.incidents_open} unresolved incident(s)`, tone: 'text-danger' },
    data.tracking_alerts_open && { to: '/app/tracking', icon: BellRing, label: `${data.tracking_alerts_open} unacknowledged tracking alert(s)`, tone: 'text-warning' },
    data.maintenance && data.maintenance.overdue_schedules > 0 && { to: '/maintenance/schedules', icon: Wrench, label: `${data.maintenance.overdue_schedules} preventive schedule(s) overdue`, tone: 'text-warning' },
    data.maintenance && data.maintenance.open > 0 && { to: '/maintenance/requests?status=REQUESTED', icon: Wrench, label: `${data.maintenance.open} open maintenance request(s)`, tone: 'text-ink-faint' },
    data.finance && data.finance.awaiting_approval > 0 && { to: '/app/expenses?status=PENDING', icon: Receipt, label: `${data.finance.awaiting_approval} expense(s) awaiting approval`, tone: 'text-ink-faint' },
    data.finance && data.finance.fuel_awaiting_review > 0 && { to: '/app/fuel?status=PENDING', icon: Receipt, label: `${data.finance.fuel_awaiting_review} fuel record(s) to review`, tone: 'text-ink-faint' },
  ].filter(Boolean) as { to: string; icon: typeof Route; label: string; tone: string }[];

  return (
    <Card>
      <CardHeader title="Needs attention" />
      {items.length === 0 ? <p className="px-5 py-6 text-sm text-ink-faint">Nothing needs your attention right now.</p> : (
        <ul className="divide-y divide-line">
          {items.map((i) => (
            <li key={i.label}><Link to={i.to} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-surface-muted"><i.icon className={cn('h-4 w-4', i.tone)} /><span className="flex-1">{i.label}</span><span className="text-ink-faint">→</span></Link></li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function Operations({ data }: { data: CompanyOverview }) {
  const series = data.trips?.series.map((p) => ({ ...p, label: new Date(`${p.date}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) }));
  return (
    <div className="mt-6 grid gap-6 xl:grid-cols-5">
      {series && (
        <Card className="h-fit xl:col-span-3">
          <CardHeader title="Trips finished, last 14 days" />
          <div className="h-64 px-3 pb-4">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={series} margin={{ left: -20, right: 8, top: 8 }}>
                <CartesianGrid vertical={false} stroke="var(--line)" />
                <XAxis dataKey="label" tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 11 }} />
                <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: 'var(--ink-faint)', fontSize: 12 }} />
                <Tooltip cursor={{ fill: 'var(--surface-sunken)' }} contentStyle={{ background: 'var(--surface)', border: '1px solid var(--line)', borderRadius: 12, fontSize: 13 }} />
                <Bar dataKey="completed" name="Completed" stackId="a" fill="var(--brand)" maxBarSize={36} />
                <Bar dataKey="failed" name="Failed" stackId="a" fill="var(--danger)" radius={[6, 6, 0, 0]} maxBarSize={36} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </Card>
      )}
      <div className={cn('space-y-6', series ? 'xl:col-span-2' : 'xl:col-span-5')}>
        <Attention data={data} />
        {data.expiring_documents && (
          <Card>
            <CardHeader title={<span className="flex items-center gap-2"><FileWarning className="h-4 w-4 text-warning" /> Documents expiring within 30 days</span>} />
            {data.expiring_documents.length === 0 ? <p className="px-5 py-6 text-sm text-ink-faint">No documents expiring soon.</p> : (
              <ul className="divide-y divide-line">
                {data.expiring_documents.map((d) => (
                  <li key={d.id}>
                    <Link to={`/app/${d.owner.kind === 'vehicle' ? 'vehicles' : 'drivers'}/${d.owner.id}?tab=documents`} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-surface-muted">
                      <span className="flex-1"><span className="font-semibold">{d.owner.name}</span> · {d.type}</span>
                      <span className={cn('text-xs font-semibold', (d.days_left ?? 0) < 0 ? 'text-danger' : (d.days_left ?? 0) <= 7 ? 'text-warning' : 'text-ink-muted')}>
                        {(d.days_left ?? 0) < 0 ? `expired ${formatDate(d.expiry_date)}` : `${d.days_left} d · ${formatDate(d.expiry_date)}`}
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
        {data.vehicles && Object.keys(data.vehicles).length > 0 && (
          <Card>
            <CardHeader title="Fleet status" />
            <ul className="grid grid-cols-2 gap-px bg-line">
              {Object.entries(data.vehicles).map(([status, n]) => (
                <li key={status}><Link to={`/app/vehicles?status=${status}`} className="flex items-center justify-between bg-surface px-5 py-3 text-sm hover:bg-surface-muted"><span className="text-ink-muted">{humanize(status.toLowerCase())}</span><span className="font-semibold">{n}</span></Link></li>
              ))}
            </ul>
          </Card>
        )}
      </div>
    </div>
  );
}
