import { useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import type { DatesSetArg, EventClickArg } from '@fullcalendar/core';
import { AlertTriangle, Clock, PackageOpen, Plus, Truck, UserX } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useDispatchBoard, useTripCalendar } from '@/api/operations';
import { DomainStatus, STATUS_COLORS } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { PageHeader, StatCard } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { formatDateTime } from '@/lib/utils';
import type { Order, Trip } from '@/types/models';
import { TripForm } from './TripForm';

function TripRow({ trip }: { trip: Trip }) {
  return (
    <li>
      <Link to={`/app/trips/${trip.id}`} className="flex items-center gap-3 px-4 py-2.5 hover:bg-surface-muted">
        <div className="min-w-0 flex-1">
          <div className="text-sm font-semibold">{trip.reference}</div>
          <div className="truncate text-xs text-ink-faint">{formatDateTime(trip.planned_departure_at)} · {trip.destination_address}</div>
        </div>
        <DomainStatus status={trip.status} />
      </Link>
    </li>
  );
}

function OrderRow({ order }: { order: Order }) {
  return (
    <li>
      <Link to={`/app/orders/${order.id}`} className="flex items-center gap-3 px-4 py-2.5 hover:bg-surface-muted">
        <div className="min-w-0 flex-1">
          <div className="text-sm font-semibold">{order.reference}</div>
          <div className="truncate text-xs text-ink-faint">{order.customer?.name} · {order.delivery_address}</div>
        </div>
        <DomainStatus status={order.priority} />
      </Link>
    </li>
  );
}

function Queue<T>({ title, icon, items, render, empty }: { title: string; icon: React.ReactNode; items: T[] | undefined; render: (t: T) => React.ReactNode; empty: string }) {
  return (
    <Card>
      <CardHeader title={<span className="flex items-center gap-2">{icon}{title}{items && <span className="rounded-full bg-surface-sunken px-2 text-xs tabular">{items.length}</span>}</span>} />
      {!items ? <CardSkeleton lines={2} /> : items.length === 0 ? <p className="px-5 py-4 text-sm text-ink-faint">{empty}</p> : <ul className="max-h-72 divide-y divide-line overflow-y-auto">{items.map(render)}</ul>}
    </Card>
  );
}

export default function DispatchPage() {
  const canCreate = usePermission('trips.manage');
  const navigate = useNavigate();
  const board = useDispatchBoard();
  const [range, setRange] = useState<{ start: string; end: string } | null>(null);
  const calendar = useTripCalendar(range);
  const [creating, setCreating] = useState(false);
  const b = board.data;

  const events = useMemo(() => (calendar.data ?? []).map((t) => ({
    id: String(t.id),
    title: `${t.reference}${t.driver ? ` · ${t.driver.full_name}` : ' · unassigned'}`,
    start: t.planned_departure_at ?? undefined,
    end: t.expected_arrival_at ?? undefined,
    backgroundColor: STATUS_COLORS[t.status] ?? '#15803d',
    borderColor: 'transparent',
    textColor: '#ffffff',
  })), [calendar.data]);

  return (
    <>
      <PageHeader title="Trip planning" description="Schedule, assign and monitor trips. Items that need action are listed on the right."
        actions={canCreate && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Plan trip</Button>} />

      <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard tone="brand" label="Under way" value={b?.running.length ?? '—'} icon={<Truck className="h-5 w-5" />} />
        <StatCard label="To assign" value={b?.needs_assignment.length ?? '—'} icon={<UserX className="h-5 w-5" />} />
        <StatCard label="Orders to plan" value={b?.counts.unplanned_orders ?? '—'} hint={b ? `${b.counts.pending_orders} awaiting confirmation` : undefined} icon={<PackageOpen className="h-5 w-5" />} />
        <StatCard label="Delayed trips" value={b?.counts.delayed_trips ?? '—'} icon={<AlertTriangle className="h-5 w-5" />} />
      </div>

      <div className="grid gap-6 2xl:grid-cols-[minmax(0,1fr)_380px]">
        <Card className="fleet-calendar overflow-hidden p-4">
          <FullCalendar
            plugins={[timeGridPlugin, dayGridPlugin, interactionPlugin]}
            initialView="timeGridWeek"
            headerToolbar={{ left: 'prev,next today', center: 'title', right: 'timeGridDay,timeGridWeek,dayGridMonth' }}
            height="auto"
            nowIndicator
            slotMinTime="05:00:00"
            slotMaxTime="23:00:00"
            firstDay={1}
            allDaySlot={false}
            events={events}
            datesSet={(arg: DatesSetArg) => setRange({ start: arg.start.toISOString(), end: arg.end.toISOString() })}
            eventClick={(arg: EventClickArg) => navigate(`/app/trips/${arg.event.id}`)}
          />
          {calendar.data && calendar.data.length === 0 && <EmptyState title="No trips this period" />}
        </Card>

        <div className="space-y-4">
          <Queue title="Needs assignment" icon={<UserX className="h-4 w-4 text-warning" />} items={b?.needs_assignment} render={(t) => <TripRow key={t.id} trip={t} />} empty="Every scheduled trip has a driver." />
          <Queue title="Late starts" icon={<Clock className="h-4 w-4 text-danger" />} items={b?.late_starts} render={(t) => <TripRow key={t.id} trip={t} />} empty="No trips are late to start." />
          <Queue title="Awaiting driver response" icon={<Clock className="h-4 w-4 text-info" />} items={b?.awaiting_driver} render={(t) => <TripRow key={t.id} trip={t} />} empty="No pending driver responses." />
          <Queue title="Under way" icon={<Truck className="h-4 w-4 text-accent" />} items={b?.running} render={(t) => <TripRow key={t.id} trip={t} />} empty="No trips are running." />
          <Queue title="Orders to plan" icon={<PackageOpen className="h-4 w-4 text-brand" />} items={b?.unplanned_orders} render={(o) => <OrderRow key={o.id} order={o} />} empty="All confirmed orders are planned." />
          <Queue title="Failed deliveries" icon={<AlertTriangle className="h-4 w-4 text-danger" />} items={b?.failed_orders} render={(o) => <OrderRow key={o.id} order={o} />} empty="No failed deliveries to resolve." />
        </div>
      </div>
      {creating && <TripForm trip={null} onClose={() => setCreating(false)} onSaved={(t) => navigate(`/app/trips/${t.id}`)} />}
    </>
  );
}
