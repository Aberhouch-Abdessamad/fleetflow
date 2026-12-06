import { Link } from 'react-router';
import { ChevronRight, ClipboardList, MapPin, Navigation, Truck } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { useMyTrips } from '@/api/operations';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Card } from '@/components/ui/Card';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { formatDateTime } from '@/lib/utils';
import type { Trip } from '@/types/models';

export function DriverTripCard({ trip }: { trip: Trip }) {
  return (
    <Link to={`/driver/trips/${trip.id}`} className="block rounded-xl border border-line bg-surface p-4 shadow-card active:scale-[0.99]">
      <div className="flex items-center justify-between gap-2">
        <span className="font-semibold">{trip.reference}</span>
        <DomainStatus status={trip.status} />
      </div>
      <div className="mt-2 space-y-1 text-sm text-ink-muted">
        <div className="flex items-center gap-2"><MapPin className="h-4 w-4 shrink-0" /> <span className="truncate">{trip.origin_address} → {trip.destination_address}</span></div>
        <div className="flex items-center gap-2"><Truck className="h-4 w-4 shrink-0" /> {trip.vehicle?.registration_number ?? '—'} · {trip.orders_count ?? trip.stops?.length ?? 0} stops</div>
      </div>
      <div className="mt-3 flex items-center justify-between text-sm">
        <span className="font-semibold">{formatDateTime(trip.planned_departure_at)}</span>
        <ChevronRight className="h-4 w-4 text-ink-faint" />
      </div>
    </Link>
  );
}

export default function DriverHomePage() {
  const user = useCurrentUser();
  const active = useMyTrips('active');
  const upcoming = useMyTrips('upcoming');
  const firstName = user.name.split(' ')[0];
  const pending = (upcoming.data?.data ?? []).filter((t) => t.status === 'ASSIGNED');
  const accepted = (upcoming.data?.data ?? []).filter((t) => t.status === 'ACCEPTED');

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-semibold">Hello, {firstName}</h1>
      </div>

      {active.data?.data[0] && (
        <Link to={`/driver/trips/${active.data.data[0].id}`} className="block rounded-xl border border-line bg-surface p-5 shadow-card transition-colors hover:border-brand/40">
          <div className="flex items-center gap-2 text-xs font-medium text-brand"><Navigation className="h-4 w-4" /> Active trip</div>
          <div className="mt-2 text-lg font-semibold">{active.data.data[0].reference}</div>
          <div className="mt-0.5 text-sm text-ink-muted">{active.data.data[0].destination_address}</div>
          <div className="mt-4 inline-flex h-10 w-full items-center justify-center gap-1 rounded-lg bg-brand text-sm font-medium text-brand-ink">Continue trip <ChevronRight className="h-4 w-4" /></div>
        </Link>
      )}

      <section>
        <h2 className="mb-2 text-sm font-semibold">Needs your answer {pending.length > 0 && <span className="ml-1 rounded-full bg-warning-soft px-2 text-xs text-warning">{pending.length}</span>}</h2>
        {upcoming.isLoading ? <Card><CardSkeleton lines={2} /></Card> : pending.length === 0 ? (
          <p className="rounded-xl border border-dashed border-line px-4 py-5 text-center text-sm text-ink-faint">No new assignments.</p>
        ) : <div className="space-y-3">{pending.map((t) => <DriverTripCard key={t.id} trip={t} />)}</div>}
      </section>

      <section>
        <h2 className="mb-2 text-sm font-semibold">Upcoming</h2>
        {upcoming.isLoading ? <Card><CardSkeleton lines={2} /></Card> : accepted.length === 0 ? (
          <Card><EmptyState icon={<ClipboardList className="h-5 w-5" />} title="Nothing scheduled" description="Accepted trips appear here." /></Card>
        ) : <div className="space-y-3">{accepted.map((t) => <DriverTripCard key={t.id} trip={t} />)}</div>}
      </section>
    </div>
  );
}
