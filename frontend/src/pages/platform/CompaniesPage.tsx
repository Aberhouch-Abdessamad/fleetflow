import { useNavigate } from 'react-router';
import { Building2 } from 'lucide-react';
import { usePlatformCompanies, usePlatformStats } from '@/api/platform';
import { StatusBadge } from '@/components/ui/Badge';
import { Card } from '@/components/ui/Card';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { countryName, formatDate } from '@/lib/utils';
import type { Company, CompanyStatus } from '@/types/models';

type TabValue = '' | CompanyStatus;

const columns: Column<Company>[] = [
  {
    key: 'name',
    header: 'Company',
    sortKey: 'name',
    cell: (c) => (
      <div className="min-w-0">
        <div className="truncate font-semibold">{c.name}</div>
        <div className="truncate text-xs text-ink-faint">{c.legal_name} · {c.registration_number}</div>
      </div>
    ),
  },
  { key: 'location', header: 'Location', cell: (c) => <span className="text-ink-muted">{c.city}, {countryName(c.country)}</span> },
  { key: 'users', header: 'Users', cell: (c) => <span className="tabular">{c.users_count ?? '—'}</span> },
  { key: 'status', header: 'Status', sortKey: 'status', cell: (c) => <StatusBadge status={c.status} /> },
  { key: 'submitted', header: 'Submitted', sortKey: 'submitted_at', cell: (c) => <span className="tabular text-ink-muted">{formatDate(c.submitted_at)}</span> },
];

interface CompaniesPageProps {
  /** Approval queue mode: only PENDING companies, oldest first. */
  approvals?: boolean;
}

export default function CompaniesPage({ approvals = false }: CompaniesPageProps) {
  const navigate = useNavigate();
  const list = useListState({ sort: approvals ? 'submitted_at' : '-created_at', filters: ['status'] });
  const stats = usePlatformStats();

  const params = approvals ? { ...list.params, status: 'PENDING' } : list.params;
  const query = usePlatformCompanies(params);
  const byStatus = stats.data?.companies.by_status;

  return (
    <>
      <PageHeader
        title={approvals ? 'Company approvals' : 'Companies'}
        description={
          approvals
            ? 'Registrations waiting for your decision.'
            : 'Every tenant on the platform. Open a company to review, suspend or reactivate it.'
        }
        breadcrumbs={[{ label: 'Platform', to: '/platform' }, { label: approvals ? 'Approvals' : 'Companies' }]}
      />

      <Card>
        <div className="border-b border-line">
          {approvals ? (
            <div className="px-4 pt-3 text-sm text-ink-muted">{query.data ? `${query.data.meta.total} waiting for review` : ' '}</div>
          ) : (
            <Tabs<TabValue>
              variant="underline"
              className="px-4"
              value={(list.params.status as TabValue) ?? ''}
              onChange={(v) => list.setFilter('status', v)}
              items={[
                { value: '', label: 'All', count: stats.data?.companies.total },
                { value: 'PENDING', label: 'Pending', count: byStatus?.PENDING },
                { value: 'ACTIVE', label: 'Active', count: byStatus?.ACTIVE },
                { value: 'SUSPENDED', label: 'Suspended', count: byStatus?.SUSPENDED },
                { value: 'REJECTED', label: 'Rejected', count: byStatus?.REJECTED },
              ]}
            />
          )}
          <div className="px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Search name, number, email…" />
          </div>
        </div>
        <DataTable
          columns={columns}
          rows={query.data?.data}
          rowKey={(c) => c.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          onRetry={() => void query.refetch()}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(c) => navigate(`/platform/companies/${c.id}`)}
          empty={
            <EmptyState
              icon={<Building2 className="h-5 w-5" />}
              title={approvals ? 'Nothing to review' : 'No companies found'}
              description={approvals ? 'New registrations will appear here.' : 'Try another search or status filter.'}
            />
          }
        />
      </Card>
    </>
  );
}
