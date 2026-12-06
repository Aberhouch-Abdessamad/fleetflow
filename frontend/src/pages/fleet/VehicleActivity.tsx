import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { useVehicleActivity } from '@/api/reports';
import { useCompanySettings } from '@/api/company';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Card, CardHeader } from '@/components/ui/Card';
import { StatCard } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { formatDate, formatDateTime, formatMoney, formatNumber, humanize } from '@/lib/utils';
import type { Vehicle } from '@/types/models';

function Section({ title, empty, children, count }: { title: string; empty: string; count: number; children: ReactNode }) {
  return (
    <Card>
      <CardHeader title={title} />
      {count === 0 ? <p className="px-5 py-5 text-sm text-ink-faint">{empty}</p> : <ul className="divide-y divide-line">{children}</ul>}
    </Card>
  );
}

/** Trips, fuel, maintenance, incidents and costs for one vehicle (sections follow the user's permissions). */
export function VehicleActivity({ vehicle }: { vehicle: Vehicle }) {
  const { data, isLoading, error, refetch } = useVehicleActivity(vehicle.id);
  const settings = useCompanySettings();
  const cur = settings.data?.currency ?? 'USD';

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !data) return <Card><CardSkeleton lines={6} /></Card>;

  return (
    <div className="space-y-6">
      {(data.costs_12m || data.fuel_avg_l_100km !== undefined) && (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {data.costs_12m && <>
            <StatCard tone="brand" label="Cost, last 12 months" value={formatMoney(data.costs_12m.fuel + data.costs_12m.maintenance + data.costs_12m.other, cur)} />
            <StatCard label="Fuel" value={formatMoney(data.costs_12m.fuel, cur)} />
            <StatCard label="Maintenance" value={formatMoney(data.costs_12m.maintenance, cur)} />
          </>}
          {data.fuel_avg_l_100km !== undefined && <StatCard label="Average consumption" value={data.fuel_avg_l_100km !== null ? `${formatNumber(data.fuel_avg_l_100km, 1)} L/100km` : '—'} hint="Approved full-tank fills" />}
        </div>
      )}
      <div className="grid items-start gap-6 xl:grid-cols-2">
        {data.trips && (
          <Section title="Recent trips" empty="No trips yet." count={data.trips.length}>
            {data.trips.map((t) => (
              <li key={t.id}><Link to={`/app/trips/${t.id}`} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-surface-muted">
                <span className="min-w-0 flex-1"><span className="font-semibold">{t.reference}</span> → {t.destination}<span className="block text-xs text-ink-faint">{formatDateTime(t.planned_departure_at)} · {t.driver ?? 'No driver'}{t.distance_km !== null && ` · ${formatNumber(t.distance_km)} km`}</span></span>
                <DomainStatus status={t.status} />
              </Link></li>
            ))}
          </Section>
        )}
        {(data.maintenance_open || data.maintenance_history) && (
          <Section title="Maintenance" empty="No maintenance recorded." count={(data.maintenance_open?.length ?? 0) + (data.maintenance_history?.length ?? 0)}>
            {data.maintenance_open?.map((m) => (
              <li key={`o${m.id}`}><Link to={`/maintenance/requests/${m.id}`} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-surface-muted">
                <span className="min-w-0 flex-1"><span className="font-semibold">{m.reference}</span> · {humanize(m.maintenance_type.toLowerCase())}<span className="block truncate text-xs text-ink-faint">{m.description}</span></span>
                <DomainStatus status={m.status} />
              </Link></li>
            ))}
            {data.maintenance_history?.map((m) => (
              <li key={`h${m.id}`} className="flex items-center gap-3 px-5 py-3 text-sm">
                <span className="flex-1">{humanize(m.maintenance_type.toLowerCase())}<span className="block text-xs text-ink-faint">{formatDate(m.performed_on)} · {formatNumber(m.odometer)} km</span></span>
                <span className="font-semibold">{formatMoney(m.total_cost, m.currency)}</span>
                {m.request_id && <Link className="text-xs text-accent hover:underline" to={`/maintenance/requests/${m.request_id}`}>View</Link>}
              </li>
            ))}
          </Section>
        )}
        {data.fuel && (
          <Section title="Fuel" empty="No fuel recorded." count={data.fuel.length}>
            {data.fuel.map((f) => (
              <li key={f.id}><Link to={`/app/fuel/${f.id}`} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-surface-muted">
                <span className="flex-1"><span className="font-semibold">{formatNumber(f.quantity_l, 1)} L</span> · {formatMoney(f.total_cost, f.currency)}<span className="block text-xs text-ink-faint">{formatDateTime(f.filled_at)} · {formatNumber(f.odometer)} km{f.consumption_l_100km !== null && ` · ${formatNumber(f.consumption_l_100km, 1)} L/100km`}{f.flags > 0 && ` · ${f.flags} flag(s)`}</span></span>
                <DomainStatus status={f.status} tones={{ PENDING: 'warning', APPROVED: 'success', REJECTED: 'danger' }} />
              </Link></li>
            ))}
          </Section>
        )}
        {data.incidents && (
          <Section title="Incidents" empty="No incidents." count={data.incidents.length}>
            {data.incidents.map((i) => (
              <li key={i.id}><Link to={`/app/incidents/${i.id}`} className="flex items-center gap-3 px-5 py-3 text-sm hover:bg-surface-muted">
                <span className="flex-1"><span className="font-semibold">{i.reference}</span> · {humanize(i.type.toLowerCase())}<span className="block text-xs text-ink-faint">{formatDateTime(i.occurred_at)} · {humanize(i.severity.toLowerCase())}</span></span>
                <DomainStatus status={i.status} tones={{ OPEN: 'danger', ACKNOWLEDGED: 'warning', RESOLVED: 'success' }} />
              </Link></li>
            ))}
          </Section>
        )}
      </div>
    </div>
  );
}
