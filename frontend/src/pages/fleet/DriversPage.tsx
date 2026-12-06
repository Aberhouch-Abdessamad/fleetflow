import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { FileWarning, Plus, UserRound } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useDriverSummary, useDrivers } from '@/api/fleet';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { ProtectedImage } from '@/components/domain/Files';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Avatar, SearchInput, Tabs } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { EmptyState } from '@/components/ui/States';
import { useListState } from '@/lib/useListState';
import { formatDate, humanize } from '@/lib/utils';
import type { Driver } from '@/types/models';
import { DriverForm } from './DriverForm';

export default function DriversPage() {
  const canManage = usePermission('drivers.manage');
  const navigate = useNavigate();
  const list = useListState({ sort: 'full_name', filters: ['status', 'approved'] });
  const query = useDrivers(list.params);
  const summary = useDriverSummary();
  const [creating, setCreating] = useState(false);

  const columns: Column<Driver>[] = [
    {
      key: 'name',
      header: 'Driver',
      sortKey: 'full_name',
      cell: (d) => (
        <div className="flex items-center gap-3">
          {d.photo ? <ProtectedImage url={d.photo.url} alt="" className="h-9 w-9 rounded-xl" /> : <Avatar name={d.full_name} size="sm" />}
          <div className="min-w-0">
            <div className="truncate font-semibold">{d.full_name}</div>
            <div className="truncate text-xs text-ink-faint">{d.phone}{d.employee_number && ` · #${d.employee_number}`}</div>
          </div>
        </div>
      ),
    },
    { key: 'license', header: 'Licence', cell: (d) => <div className="flex flex-wrap gap-1">{d.license_categories.map((c) => <Badge key={c} tone="brand">{c}</Badge>)}</div> },
    {
      key: 'expiry',
      header: 'Licence expiry',
      sortKey: 'license_expiry',
      cell: (d) => <span className={d.license_days_left !== null && d.license_days_left <= 30 ? 'font-semibold text-warning' : 'text-ink-muted'}>{formatDate(d.license_expiry)}</span>,
    },
    { key: 'branch', header: 'Branch', cell: (d) => d.branch?.name ?? <span className="text-ink-faint">—</span> },
    { key: 'portal', header: 'Portal', cell: (d) => (d.user ? <Badge tone="success">Linked</Badge> : <span className="text-xs text-ink-faint">None</span>) },
    { key: 'status', header: 'Status', sortKey: 'status', cell: (d) => (d.is_approved ? <DomainStatus status={d.status} /> : <Badge tone="warning" dot>Pending approval</Badge>) },
  ];

  const s = summary.data;
  const tab = list.params.approved === '0' ? 'PENDING' : String(list.params.status ?? '');

  return (
    <>
      <PageHeader
        title="Drivers"
        description="Driver profiles, licences, documents and availability."
        actions={
          <>
            <Link to="/app/documents?owner=driver"><Button variant="secondary" icon={<FileWarning className="h-4 w-4" />}>Document expiry</Button></Link>
            {canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Add driver</Button>}
          </>
        }
      />
      <Card>
        <div className="border-b border-line">
          <Tabs
            variant="underline"
            className="px-4"
            value={tab}
            onChange={(v) => list.setFilters(v === 'PENDING' ? { approved: '0', status: '' } : { approved: '', status: v })}
            items={[
              { value: '', label: 'All' },
              { value: 'PENDING', label: 'Pending approval', count: s?.PENDING_APPROVAL },
              ...(['AVAILABLE', 'ASSIGNED', 'ON_DUTY', 'ON_LEAVE', 'SUSPENDED'] as const).map((st) => ({ value: st, label: humanize(st.toLowerCase()), count: s?.[st] })),
            ]}
          />
          <div className="px-4 py-3">
            <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Name, phone, licence…" />
          </div>
        </div>
        <DataTable
          columns={columns}
          rows={query.data?.data}
          rowKey={(d) => d.id}
          loading={query.isLoading}
          fetching={query.isFetching}
          error={query.error}
          onRetry={() => void query.refetch()}
          sort={String(list.params.sort ?? '')}
          onSortChange={list.setSort}
          meta={query.data?.meta}
          onPageChange={list.setPage}
          onRowClick={(d) => navigate(`/app/drivers/${d.id}`)}
          empty={<EmptyState icon={<UserRound className="h-5 w-5" />} title="No drivers found" action={canManage && <Button icon={<Plus className="h-4 w-4" />} onClick={() => setCreating(true)}>Add driver</Button>} />}
        />
      </Card>
      {creating && <DriverForm driver={null} onClose={() => setCreating(false)} onSaved={(d) => navigate(`/app/drivers/${d.id}`)} />}
    </>
  );
}
