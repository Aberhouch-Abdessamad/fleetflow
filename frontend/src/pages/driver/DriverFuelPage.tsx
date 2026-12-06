import { useState } from 'react';
import { Fuel, Plus } from 'lucide-react';
import { useFuelRecords } from '@/api/finance';
import { useMyTrips } from '@/api/operations';
import { FuelForm } from '@/components/domain/FuelForm';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/utils';

export default function DriverFuelPage() {
  const { data, isLoading } = useFuelRecords({ sort: '-filled_at', per_page: 30 });
  const active = useMyTrips('active');
  const trip = active.data?.data[0];
  const [open, setOpen] = useState(false);

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-semibold">Fuel</h1>
        <Button icon={<Plus className="h-4 w-4" />} onClick={() => setOpen(true)}>Record fill</Button>
      </div>
      <p className="text-sm text-ink-muted">{trip ? `Fills are recorded against ${trip.vehicle?.registration_number ?? 'your vehicle'} on ${trip.reference}.` : 'You can record fuel during a trip or within 24 hours after finishing it.'} A receipt photo is required.</p>
      {isLoading ? <Card><CardSkeleton /></Card> : !data?.data.length ? <Card><EmptyState icon={<Fuel className="h-5 w-5" />} title="No fuel recorded yet" /></Card> : (
        <ul className="space-y-2">
          {data.data.map((r) => (
            <li key={r.id} className="rounded-xl border border-line bg-surface p-4">
              <div className="flex items-center justify-between gap-2"><span className="font-semibold">{r.reference}</span><DomainStatus status={r.status} tones={{ PENDING: 'warning', APPROVED: 'success', REJECTED: 'danger' }} /></div>
              <div className="mt-1 text-sm">{formatNumber(r.quantity_l, 2)} L · <span className="font-semibold">{formatMoney(r.total_cost, r.currency)}</span> · {r.vehicle?.registration_number}</div>
              <div className="text-xs text-ink-faint">{formatDateTime(r.filled_at)} · {formatNumber(r.odometer)} km</div>
              {r.status === 'REJECTED' && r.review_notes && <p className="mt-1 text-sm text-danger">Rejected: {r.review_notes}</p>}
            </li>
          ))}
        </ul>
      )}
      {open && <FuelForm asDriver {...(trip?.vehicle ? { vehicleLabel: `${trip.vehicle.registration_number} (${trip.reference})` } : {})} onClose={() => setOpen(false)} />}
    </div>
  );
}
