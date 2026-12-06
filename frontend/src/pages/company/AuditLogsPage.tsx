import { useAuditLogs } from '@/api/company';
import { useUsers } from '@/api/users';
import { AuditLogTable } from '@/components/domain/AuditLogTable';
import { Card } from '@/components/ui/Card';
import { DateFilter, Select } from '@/components/ui/Form';
import { SearchInput } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { usePermission } from '@/auth/usePermission';
import { useListState } from '@/lib/useListState';

export default function AuditLogsPage() {
  const list = useListState({ sort: '-created_at', filters: ['user_id', 'from', 'to'] });
  const query = useAuditLogs(list.params);
  const canListUsers = usePermission('users.view');
  const users = useUsers({ per_page: 100, sort: 'name' }, canListUsers);

  return (
    <>
      <PageHeader title="Audit logs" description="A tamper-proof record of sign-ins, configuration changes and access changes in your company." />
      <Card>
        <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
          <SearchInput value={String(list.params.search ?? '')} onChange={list.setSearch} placeholder="Search actions, e.g. user.roles" />
          {canListUsers && (
            <Select
              containerClassName="w-52"
              aria-label="User"
              placeholder="All users"
              options={(users.data?.data ?? []).map((u) => ({ value: u.id, label: u.name }))}
              value={String(list.params.user_id ?? '')}
              onChange={(e) => list.setFilter('user_id', e.target.value)}
            />
          )}
          <DateFilter label="From" value={String(list.params.from ?? '')} onChange={(v) => list.setFilter('from', v)} />
          <DateFilter label="To" value={String(list.params.to ?? '')} onChange={(v) => list.setFilter('to', v)} />
        </div>
        <AuditLogTable query={query} onPageChange={list.setPage} />
      </Card>
    </>
  );
}
