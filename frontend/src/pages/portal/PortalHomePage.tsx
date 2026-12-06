import { Link, useNavigate } from 'react-router';
import { CheckCircle2, Clock, Package, Plus, Truck } from 'lucide-react';
import { useCurrentUser } from '@/auth/AuthProvider';
import { usePortalAccount, usePortalOrders, usePortalStats } from '@/api/portal';
import { Button } from '@/components/ui/Button';
import { Card, CardHeader } from '@/components/ui/Card';
import { StatCard } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/ui/States';
import { OrderRow } from './shared';

export default function PortalHomePage() {
  const user = useCurrentUser();
  const navigate = useNavigate();
  const stats = usePortalStats();
  const open = usePortalOrders({ scope: 'open' });
  const account = usePortalAccount();
  const s = stats.data;
  const provider = account.data?.provider;

  return (
    <>
      <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-xl font-semibold text-ink sm:text-2xl">Hello, {user.name.split(' ')[0]}</h1>
          <p className="mt-1 text-sm text-ink-muted">{user.customer ? <><span className="font-medium text-ink">{user.customer.company_name ?? user.customer.name}</span> · </> : null}Place delivery orders and follow them until they arrive.</p>
        </div>
        <Button icon={<Plus className="h-4 w-4" />} onClick={() => navigate('/portal/orders/new')}>New order</Button>
      </div>

      <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard tone="brand" label="Open orders" value={s?.open ?? '—'} icon={<Package className="h-5 w-5" />} />
        <StatCard label="On the way" value={s?.on_the_way ?? '—'} icon={<Truck className="h-5 w-5" />} />
        <StatCard label="Awaiting confirmation" value={s?.awaiting_confirmation ?? '—'} icon={<Clock className="h-5 w-5" />} />
        <StatCard label="Delivered (30 days)" value={s?.delivered_30d ?? '—'} icon={<CheckCircle2 className="h-5 w-5" />} />
      </div>

      <div className="grid items-start gap-6 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader title="Open orders" actions={<Link to="/portal/orders" className="text-sm font-medium text-brand hover:underline">All orders →</Link>} />
          {open.isLoading ? <CardSkeleton /> : !open.data?.data.length ? (
            <EmptyState icon={<Package className="h-5 w-5" />} title="No open orders" description="Orders you place appear here until they are delivered."
              action={<Button icon={<Plus className="h-4 w-4" />} onClick={() => navigate('/portal/orders/new')}>Place your first order</Button>} />
          ) : (
            <div className="divide-y divide-line">{open.data.data.slice(0, 8).map((o) => <OrderRow key={o.id} order={o} />)}</div>
          )}
        </Card>

        <div className="space-y-6">
          <Card>
            <CardHeader title="How it works" />
            <ol className="space-y-3 px-5 py-4 text-sm">
              {[
                ['Place an order', 'Tell us what to collect and where it goes.'],
                ['We confirm and schedule it', 'You see the planned date as soon as it is on a trip.'],
                ['Follow the delivery', 'Live position while it is on the way.'],
                ['Proof of delivery', 'Recipient name, photo or signature once delivered.'],
              ].map(([t, d], i) => (
                <li key={t} className="flex gap-3">
                  <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-xs font-medium text-ink-muted">{i + 1}</span>
                  <span><span className="block font-medium text-ink">{t}</span><span className="text-ink-muted">{d}</span></span>
                </li>
              ))}
            </ol>
          </Card>
          {provider && (provider.email || provider.phone) && (
            <Card>
              <CardHeader title="Need help?" description={`Contact ${provider.name}`} />
              <div className="space-y-1 px-5 py-4 text-sm">
                {provider.phone && <a href={`tel:${provider.phone}`} className="block font-medium text-brand hover:underline">{provider.phone}</a>}
                {provider.email && <a href={`mailto:${provider.email}`} className="block font-medium text-brand hover:underline">{provider.email}</a>}
              </div>
            </Card>
          )}
        </div>
      </div>
    </>
  );
}
