import { useNavigate } from 'react-router';
import { Package, Plus } from 'lucide-react';
import { usePortalOrders } from '@/api/portal';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { OrderRow } from './shared';

export default function PortalOrdersPage() {
  const navigate = useNavigate();
  const list = useListState({ filters: ['scope'] });
  const scope = String(list.params.scope || 'open');
  const query = usePortalOrders({ scope, search: String(list.params.search ?? ''), page: Number(list.params.page ?? 1) });
  const meta = query.data?.meta;

  return (
    <>
      <PageHeader title="Orders" description="Everything you have sent with us."
        actions={<Button icon={<Plus className="h-4 w-4" />} onClick={() => navigate('/portal/orders/new')}>New order</Button>} />
      <Card>
        <div className="border-b border-line">
          <Tabs variant="underline" className="px-4" value={scope} onChange={(v) => list.setFilter('scope', v === 'open' ? '' : v)}
            items={[{ value: 'open', label: 'In progress' }, { value: 'delivered', label: 'Completed' }, { value: 'all', label: 'All' }]} />
          <div className="px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Reference, address or contents" />
          </div>
        </div>
        {query.error ? <ErrorState error={query.error} onRetry={() => void query.refetch()} /> : query.isLoading ? <CardSkeleton lines={6} /> : !query.data?.data.length ? (
          <EmptyState icon={<Package className="h-5 w-5" />} title={list.params.search ? 'No matching orders' : scope === 'open' ? 'No orders in progress' : 'No orders yet'}
            action={<Button icon={<Plus className="h-4 w-4" />} onClick={() => navigate('/portal/orders/new')}>New order</Button>} />
        ) : (
          <div className="divide-y divide-line">{query.data.data.map((o) => <OrderRow key={o.id} order={o} />)}</div>
        )}
        {meta && meta.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-line px-5 py-3 text-sm text-ink-muted">
            <span>{meta.from}–{meta.to} of {meta.total}</span>
            <div className="flex gap-2">
              <Button size="sm" variant="secondary" disabled={meta.current_page <= 1} onClick={() => list.setPage(meta.current_page - 1)}>Previous</Button>
              <Button size="sm" variant="secondary" disabled={meta.current_page >= meta.last_page} onClick={() => list.setPage(meta.current_page + 1)}>Next</Button>
            </div>
          </div>
        )}
      </Card>
    </>
  );
}
