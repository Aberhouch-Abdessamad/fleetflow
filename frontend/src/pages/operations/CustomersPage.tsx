import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Plus, Users } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useCustomers } from '@/api/operations';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { SearchInput } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { CustomerForm } from './CustomerForm';

export default function CustomersPage() {
  const canManage = usePermission('customers.manage');
  const navigate = useNavigate();
  const list = useListState({ sort: 'name' });
  const query = useCustomers(list.params);
  const [creating, setCreating] = useState(false);

  return (
    <>
      <PageHeader title="Customers" description="Customers, their delivery addresses and order history."
        actions={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New customer</Button>} />
      <Card>
        <div className="border-b border-line px-4 py-3"><SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Name, company, email…" /></div>
        <DataTable
          columns={[
            { key: 'name', header: 'Customer', sortKey: 'name', cell: (c) => <div><div className="font-semibold">{c.name}</div>{c.company_name && <div className="text-xs text-ink-faint">{c.company_name}</div>}</div> },
            { key: 'contact', header: 'Contact', cell: (c) => <span className="text-ink-muted">{[c.email, c.phone].filter(Boolean).join(' · ') || '—'}</span> },
            { key: 'orders', header: 'Orders', cell: (c) => <span className="tabular">{c.orders_count ?? 0}</span> },
            { key: 'status', header: 'Status', cell: (c) => <Badge tone={c.is_active ? 'success' : 'neutral'} dot>{c.is_active ? 'Active' : 'Inactive'}</Badge> },
          ]}
          rows={query.data?.data}
          rowKey={(c) => c.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(c) => navigate(`/app/customers/${c.id}`)}
          empty={<EmptyState icon={<Users className="h-5 w-5" />} title="No customers yet" action={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>New customer</Button>} />}
        />
      </Card>
      {creating && <CustomerForm customer={null} onClose={() => setCreating(false)} onSaved={(c) => navigate(`/app/customers/${c.id}`)} />}
    </>
  );
}
