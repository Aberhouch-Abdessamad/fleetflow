import { usePlatformAuditLogs } from '@/api/platform';
import { AuditLogTable } from '@/components/domain/AuditLogTable';
import { Card } from '@/components/ui/Card';
import { DateFilter, Select } from '@/components/ui/Form';
import { SearchInput } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { useListState } from '@/lib/useListState';

export default function PlatformAuditLogsPage() {
  const list = useListState({ sort: '-created_at', filters: ['scope', 'from', 'to'] });
  const query = usePlatformAuditLogs(list.params);

  return (
    <>
      <PageHeader
        title="Audit logs"
        description="Every sensitive action across the platform: sign-ins, reviews, permission changes and tenancy bypasses."
        breadcrumbs={[{ label: 'Platform', to: '/platform' }, { label: 'Audit logs' }]}
      />
      <Card>
        <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
          <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Search action or IP…" />
          <Select
            containerClassName="w-44"
            aria-label="Scope"
            value={String(list.params.scope ?? '')}
            onChange={(e) => list.setFilter('scope', e.target.value)}
            options={[
              { value: '', label: 'All events' },
              { value: 'platform', label: 'Platform only' },
              { value: 'tenant', label: 'Company events' },
            ]}
          />
          <DateFilter label="From" value={String(list.params.from ?? '')} onChange={(v) => list.setFilter('from', v)} />
          <DateFilter label="To" value={String(list.params.to ?? '')} onChange={(v) => list.setFilter('to', v)} />
        </div>
        <AuditLogTable query={query} onPageChange={list.setPage} showCompany />
      </Card>
    </>
  );
}
