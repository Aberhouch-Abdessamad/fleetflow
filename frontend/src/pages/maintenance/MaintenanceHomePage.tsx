import { useState } from 'react';
import { Link } from 'react-router';
import { AlertOctagon, CalendarClock, Plus, Wallet, Wrench } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useCompanySettings } from '@/api/company';
import { useMaintenanceOverview, useMaintenanceRequests } from '@/api/maintenance';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { formatDate, formatMoney, formatNumber, timeAgo } from '@/lib/utils';
import { MAINT_TONES, NewRequestModal, typeLabel } from './shared';

export default function MaintenanceHomePage() {
  const overview = useMaintenanceOverview();
  const queue = useMaintenanceRequests({ open: 1, sort: '-priority', per_page: 8 });
  const settings = useCompanySettings();
  const canManage = usePermission('maintenance.manage');
  const [creating, setCreating] = useState(false);
  const o = overview.data;

  if (overview.error) return <ErrorState error={overview.error} onRetry={() => void overview.refetch()} />;

  return (
    <>
      <PageHeader title="Maintenance" description="Requests, preventive schedules and workshop activity."
        actions={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New request</Button>} />
      <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard tone="brand" label="Open requests" value={o?.open ?? '—'} hint={o ? `${o.urgent_open} high or urgent` : undefined} icon={<Wrench className="h-5 w-5" />} />
        <StatCard label="In the workshop" value={o?.vehicles_in_maintenance.length ?? '—'} hint={o ? `${o.out_of_service} out of service` : undefined} icon={<AlertOctagon className="h-5 w-5" />} />
        <StatCard label="Preventive due" value={o ? o.overdue + o.due_soon : '—'} hint={o ? `${o.overdue} overdue` : undefined} icon={<CalendarClock className="h-5 w-5" />} />
        <StatCard label="Cost this month" value={o ? formatMoney(o.cost_this_month, settings.data?.currency ?? 'USD') : '—'} icon={<Wallet className="h-5 w-5" />} />
      </div>
      <div className="grid items-start gap-6 xl:grid-cols-2">
        <Card>
          <CardHeader title="Open requests" actions={<Link className="text-sm font-semibold text-accent hover:underline" to="/maintenance/requests">All requests →</Link>} />
          {queue.isLoading ? <CardSkeleton /> : !queue.data?.data.length ? <p className="px-5 py-6 text-sm text-ink-faint">No open requests.</p> : (
            <ul className="divide-y divide-line">
              {queue.data.data.map((r) => (
                <li key={r.id}><Link to={`/maintenance/requests/${r.id}`} className="flex items-center gap-3 px-5 py-3 hover:bg-surface-muted">
                  <div className="min-w-0 flex-1"><div className="text-sm font-semibold">{r.vehicle?.registration_number} · {typeLabel(r.maintenance_type)}</div><div className="truncate text-xs text-ink-muted">{r.reference} · {r.description}</div></div>
                  <DomainStatus status={r.priority} tones={MAINT_TONES} /><DomainStatus status={r.status} tones={MAINT_TONES} />
                </Link></li>
              ))}
            </ul>
          )}
        </Card>
        <div className="space-y-6">
          <Card>
            <CardHeader title="In the workshop" />
            {!o?.vehicles_in_maintenance.length ? <p className="px-5 py-6 text-sm text-ink-faint">No vehicles under maintenance.</p> : (
              <ul className="divide-y divide-line">
                {o.vehicles_in_maintenance.map((v) => (
                  <li key={v.id} className="flex items-center gap-3 px-5 py-3 text-sm">
                    <span className="flex-1 font-semibold">{v.registration_number} <span className="font-normal text-ink-muted">{v.name}</span></span>
                    {v.request && <Link className="text-accent hover:underline" to={`/maintenance/requests/${v.request.id}`}>{v.request.reference} · since {timeAgo(v.request.started_at)}</Link>}
                  </li>
                ))}
              </ul>
            )}
          </Card>
          <Card>
            <CardHeader title="Preventive maintenance due" actions={<Link className="text-sm font-semibold text-accent hover:underline" to="/maintenance/schedules">Schedules →</Link>} />
            {!o?.due_list.length ? <p className="px-5 py-6 text-sm text-ink-faint">Nothing due soon.</p> : (
              <ul className="divide-y divide-line">
                {o.due_list.map((d) => (
                  <li key={d.schedule_id} className="flex items-center gap-3 px-5 py-3 text-sm">
                    <span className="flex-1"><span className="font-semibold">{d.vehicle.registration_number}</span> · {typeLabel(d.maintenance_type)}
                      <span className="block text-xs text-ink-muted">{[d.next_due_on && `due ${formatDate(d.next_due_on)}`, d.next_due_km !== null && `at ${formatNumber(d.next_due_km)} km`].filter(Boolean).join(' · ')}</span></span>
                    <DomainStatus status={d.state} tones={MAINT_TONES} />
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </div>
      </div>
      {creating && <NewRequestModal onClose={() => setCreating(false)} />}
    </>
  );
}
