import { useState } from 'react';
import { CheckCircle2, ShieldAlert, Truck, UserRound } from 'lucide-react';
import { useAvailability, useTripAction } from '@/api/operations';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { Spinner } from '@/components/ui/Spinner';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { cn } from '@/lib/utils';
import type { Trip } from '@/types/models';

/**
 * Pick a vehicle, then a driver. Every option shows the server's reasons it
 * cannot take the trip (overlap, documents, licence, capacity, status).
 * The server re-validates under row locks when the assignment is saved.
 */
export function AssignModal({ trip, onClose }: { trip: Trip; onClose: () => void }) {
  const [vehicleId, setVehicleId] = useState<number | null>(trip.vehicle?.id ?? null);
  const [driverId, setDriverId] = useState<number | null>(trip.driver?.id ?? null);
  const availability = useAvailability(trip.id, vehicleId, true);
  const assign = useTripAction(trip.id);
  const toast = useToast();
  const [errors, setErrors] = useState<string[]>([]);
  const [showBlocked, setShowBlocked] = useState(false);

  const submit = async () => {
    if (!vehicleId || !driverId) return;
    setErrors([]);
    try {
      await assign.mutateAsync({ action: 'assign', vehicle_id: vehicleId, driver_id: driverId });
      toast.success('Assigned', 'The driver has been notified to accept the trip.');
      onClose();
    } catch (e) {
      setErrors(isApiError(e) ? [e.message, ...Object.values(e.errors).flat()] : ['Assignment failed']);
    }
  };

  const vehicles = availability.data?.vehicles ?? [];
  const drivers = availability.data?.drivers ?? [];
  const visible = <T extends { blockers: string[] }>(rows: T[]) => (showBlocked ? rows : rows.filter((r) => r.blockers.length === 0));

  return (
    <Modal open onClose={onClose} locked={assign.isPending} size="lg" title={`Assign ${trip.reference}`}
      description={`${trip.cargo_weight_kg.toLocaleString()} kg · ${new Date(trip.planned_departure_at ?? '').toLocaleString()} → ${new Date(trip.expected_arrival_at ?? '').toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`}
      footer={<>
        <label className="mr-auto flex items-center gap-2 text-xs text-ink-muted"><input type="checkbox" checked={showBlocked} onChange={(e) => setShowBlocked(e.target.checked)} /> Show unavailable</label>
        <Button variant="secondary" onClick={onClose}>Cancel</Button>
        <Button onClick={() => void submit()} loading={assign.isPending} disabled={!vehicleId || !driverId}>Assign & notify driver</Button>
      </>}>
      {availability.isLoading ? <div className="flex justify-center py-10"><Spinner /></div> : (
        <div className="grid gap-5 md:grid-cols-2">
          {errors.length > 0 && (
            <div role="alert" className="rounded-xl border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger md:col-span-2">
              <ul className="list-disc pl-5">{errors.map((e) => <li key={e}>{e}</li>)}</ul>
            </div>
          )}
          {([
            ['Vehicle', Truck, visible(vehicles).map((r) => ({ id: r.vehicle.id, title: r.vehicle.registration_number, sub: `${r.vehicle.name} · ${r.vehicle.capacity_kg.toLocaleString()} kg · ${r.vehicle.category?.name ?? ''}`, blockers: r.blockers })), vehicleId, (id: number) => { setVehicleId(id); }],
            ['Driver', UserRound, visible(drivers).map((r) => ({ id: r.driver.id, title: r.driver.full_name, sub: `Licence ${r.driver.license_categories.join(', ')}`, blockers: r.blockers })), driverId, setDriverId],
          ] as const).map(([label, Icon, rows, selected, select]) => (
            <section key={label}>
              <h3 className="mb-2 flex items-center gap-2 text-[13px] font-semibold"><Icon className="h-4 w-4" /> {label}</h3>
              {label === 'Driver' && !vehicleId && <p className="mb-2 text-xs text-ink-faint">Pick a vehicle first to check licence compatibility.</p>}
              <ul className="max-h-[50vh] space-y-1.5 overflow-y-auto pr-1">
                {rows.length === 0 && <li className="rounded-xl border border-dashed border-line p-4 text-center text-sm text-ink-faint">No {label.toLowerCase()}s available for this window.</li>}
                {rows.map((r) => {
                  const ok = r.blockers.length === 0;
                  const active = selected === r.id;
                  return (
                    <li key={r.id}>
                      <button type="button" disabled={!ok} onClick={() => select(r.id)}
                        className={cn('w-full rounded-xl border px-3 py-2.5 text-left transition', active ? 'border-brand bg-brand-soft' : 'border-line hover:border-accent', !ok && 'cursor-not-allowed opacity-70 hover:border-line')}>
                        <span className="flex items-center gap-2">
                          {ok ? <CheckCircle2 className="h-4 w-4 text-success" /> : <ShieldAlert className="h-4 w-4 text-warning" />}
                          <span className="font-semibold">{r.title}</span>
                        </span>
                        <span className="block pl-6 text-xs text-ink-muted">{r.sub}</span>
                        {!ok && <span className="block pl-6 text-xs text-warning">{r.blockers.join(' · ')}</span>}
                      </button>
                    </li>
                  );
                })}
              </ul>
            </section>
          ))}
        </div>
      )}
    </Modal>
  );
}
