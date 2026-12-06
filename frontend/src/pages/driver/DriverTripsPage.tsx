import { useState } from 'react';
import { ClipboardList } from 'lucide-react';
import { useMyTrips } from '@/api/operations';
import { Card } from '@/components/ui/Card';
import { Tabs } from '@/components/ui/Misc';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { DriverTripCard } from './DriverHomePage';

export default function DriverTripsPage() {
  const [scope, setScope] = useState<'upcoming' | 'active' | 'history'>('upcoming');
  const trips = useMyTrips(scope);
  return (
    <div className="space-y-4">
      <h1 className="text-xl font-semibold">My trips</h1>
      <Tabs fill value={scope} onChange={setScope} items={[{ value: 'upcoming', label: 'Upcoming' }, { value: 'active', label: 'Active' }, { value: 'history', label: 'History' }]} />
      {trips.isLoading ? <Card><CardSkeleton /></Card> : trips.data?.data.length ? (
        <div className="space-y-3">{trips.data.data.map((t) => <DriverTripCard key={t.id} trip={t} />)}</div>
      ) : <Card><EmptyState icon={<ClipboardList className="h-5 w-5" />} title="No trips" /></Card>}
    </div>
  );
}
