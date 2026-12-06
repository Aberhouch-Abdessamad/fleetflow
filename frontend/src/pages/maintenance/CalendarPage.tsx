import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import type { DatesSetArg, EventClickArg } from '@fullcalendar/core';
import { useMaintenanceCalendar } from '@/api/maintenance';
import { Card } from '@/components/ui/Card';
import { PageHeader } from '@/components/ui/Page';

const COLORS: Record<string, string> = { REQUESTED: '#d97706', APPROVED: '#2563eb', IN_PROGRESS: '#0891b2', COMPLETED: '#16a34a', DUE: '#9ca3af' };

export default function CalendarPage() {
  const navigate = useNavigate();
  const [range, setRange] = useState<{ from: string; to: string } | null>(null);
  const { data } = useMaintenanceCalendar(range);
  const events = useMemo(() => (data ?? []).map((e) => ({
    id: e.id, title: e.title, start: e.date, allDay: true,
    backgroundColor: COLORS[e.status] ?? '#15803d', borderColor: COLORS[e.status] ?? '#15803d',
    extendedProps: e,
  })), [data]);

  return (
    <>
      <PageHeader title="Maintenance calendar" description="Planned workshop jobs and preventive due dates." />
      <div className="mb-3 flex flex-wrap gap-4 text-xs text-ink-muted">
        {Object.entries(COLORS).map(([k, c]) => <span key={k} className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full" style={{ background: c }} />{k === 'DUE' ? 'Preventive due' : k.replace('_', ' ').toLowerCase()}</span>)}
      </div>
      <Card className="fleet-calendar p-4">
        <FullCalendar
          plugins={[dayGridPlugin]}
          initialView="dayGridMonth"
          headerToolbar={{ left: 'prev,next today', center: 'title', right: '' }}
          height="auto"
          firstDay={1}
          events={events}
          datesSet={(arg: DatesSetArg) => setRange({ from: arg.start.toISOString().slice(0, 10), to: arg.end.toISOString().slice(0, 10) })}
          eventClick={(arg: EventClickArg) => {
            const e = arg.event.extendedProps as { kind: string; request_id?: number; vehicle_id?: number };
            navigate(e.kind === 'request' ? `/maintenance/requests/${e.request_id}` : `/maintenance/schedules?vehicle_id=${e.vehicle_id}`);
          }}
        />
      </Card>
    </>
  );
}
