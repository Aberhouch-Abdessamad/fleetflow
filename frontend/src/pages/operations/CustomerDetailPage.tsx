import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { Globe, MapPin, Pencil, Plus, Star, Trash2, UserPlus } from 'lucide-react';
import { useForm } from 'react-hook-form';
import { usePermission } from '@/auth/usePermission';
import { useCustomer, useDeleteAddress, useOrders, useSaveAddress } from '@/api/operations';
import { useCustomerPortalUsers, useInvitePortalUser, usePortalUserAction } from '@/api/portal';
import { AddressModal } from '@/components/domain/AddressModal';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Input } from '@/components/ui/Form';
import { DetailRow } from '@/components/ui/Misc';
import { Modal } from '@/components/ui/Modal';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import { formatDate } from '@/lib/utils';
import type { CustomerAddress } from '@/types/models';
import { CustomerForm } from './CustomerForm';

function InviteModal({ customerId, onClose }: { customerId: number; onClose: () => void }) {
  const invite = useInvitePortalUser(customerId);
  const toast = useToast();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<{ name: string; email: string; phone: string; job_title: string }>();
  const onSubmit = handleSubmit(async (v) => {
    try {
      await invite.mutateAsync({ name: v.name, email: v.email, phone: v.phone.trim() || null, job_title: v.job_title.trim() || null });
      toast.success('Invitation sent', `${v.email} will receive a link to set a password.`);
      onClose();
    } catch (e) {
      if (!applyApiErrors(e, (f, err) => setError(f as 'name', err))) toast.apiError(e);
    }
  });
  return (
    <Modal open onClose={onClose} locked={invite.isPending} title="Invite to the customer portal"
      description="They can place orders for this customer, follow deliveries and see proof of delivery. They never see your other customers or your back office."
      footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="invite-form" loading={invite.isPending}>Send invitation</Button></>}>
      <form id="invite-form" onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2" noValidate>
        <Input label="Full name" required error={errors.name?.message} {...register('name', { required: 'Required' })} />
        <Input label="Email" type="email" required error={errors.email?.message} {...register('email', { required: 'Required' })} />
        <Input label="Phone" type="tel" error={errors.phone?.message} {...register('phone')} />
        <Input label="Job title" placeholder="e.g. Logistics manager" error={errors.job_title?.message} {...register('job_title')} />
      </form>
    </Modal>
  );
}

function PortalAccessCard({ customerId, customerActive, canManage }: { customerId: number; customerActive: boolean; canManage: boolean }) {
  const users = useCustomerPortalUsers(customerId);
  const action = usePortalUserAction(customerId);
  const toast = useToast();
  const [inviting, setInviting] = useState(false);
  const run = (userId: number, a: 'activate' | 'deactivate' | 'resend_invite', done: string) =>
    action.mutate({ userId, action: a }, { onSuccess: () => toast.success(done), onError: (e) => toast.apiError(e) });

  return (
    <Card>
      <CardHeader title="Portal access" description="Contacts who order and track online."
        actions={canManage && <Button size="sm" variant="secondary" icon={<UserPlus className="h-4 w-4" />} disabled={!customerActive} onClick={() => setInviting(true)}>Invite</Button>} />
      {!customerActive && <p className="border-b border-line px-5 py-2.5 text-xs text-ink-muted">This customer is inactive, so its portal users cannot sign in.</p>}
      {users.isLoading ? <CardSkeleton lines={2} /> : users.error ? <ErrorState error={users.error} onRetry={() => void users.refetch()} /> : !users.data?.length ? (
        <EmptyState icon={<Globe className="h-5 w-5" />} title="No portal users" description={canManage ? 'Invite a contact so they can place and follow orders themselves.' : undefined} />
      ) : (
        <ul className="divide-y divide-line">
          {users.data.map((u) => (
            <li key={u.id} className="px-5 py-3.5">
              <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2 text-sm font-medium text-ink">{u.name}
                  {!u.is_active ? <Badge tone="neutral">Deactivated</Badge> : !u.last_login_at ? <Badge tone="warning">Invited</Badge> : <Badge tone="success">Active</Badge>}
                </div>
                <div className="truncate text-xs text-ink-muted">{u.email}{u.job_title ? ` · ${u.job_title}` : ''}</div>
                <div className="text-xs text-ink-faint">{u.last_login_at ? `Last signed in ${formatDate(u.last_login_at)}` : 'Never signed in'}</div>
              </div>
              {canManage && (
                <div className="-ml-2.5 mt-1.5 flex gap-1">
                  {u.is_active && !u.last_login_at && <Button size="sm" variant="ghost" disabled={action.isPending} onClick={() => run(u.id, 'resend_invite', 'Invitation sent again')}>Resend invite</Button>}
                  {u.is_active
                    ? <Button size="sm" variant="ghost" disabled={action.isPending} onClick={() => run(u.id, 'deactivate', `${u.name} can no longer sign in`)}>Deactivate</Button>
                    : <Button size="sm" variant="ghost" disabled={action.isPending} onClick={() => run(u.id, 'activate', `${u.name} reactivated`)}>Activate</Button>}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {inviting && <InviteModal customerId={customerId} onClose={() => setInviting(false)} />}
    </Card>
  );
}

export default function CustomerDetailPage() {
  const id = Number(useParams().id);
  const navigate = useNavigate();
  const { data: customer, error, isLoading, refetch } = useCustomer(id);
  const orders = useOrders({ customer_id: id, sort: '-created_at', per_page: 10 });
  const canManage = usePermission('customers.manage');
  const delAddr = useDeleteAddress();
  const saveAddr = useSaveAddress(id);
  const toast = useToast();
  const [editing, setEditing] = useState(false);
  const [address, setAddress] = useState<CustomerAddress | null | undefined>(undefined);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !customer) return <Card><CardSkeleton /></Card>;

  return (
    <>
      <PageHeader breadcrumbs={[{ label: 'Customers', to: '/app/customers' }, { label: customer.name }]} title={customer.name} description={customer.company_name ?? undefined}
        actions={canManage && <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setEditing(true)}>Edit</Button>} />
      <div className="grid items-start gap-6 xl:grid-cols-3">
        <div className="space-y-6">
        <Card>
          <CardHeader title="Details" />
          <CardBody className="py-1"><dl className="divide-y divide-line">
            <DetailRow label="Email">{customer.email ?? '—'}</DetailRow>
            <DetailRow label="Phone">{customer.phone ?? '—'}</DetailRow>
            <DetailRow label="Billing">{customer.billing_address ?? '—'}</DetailRow>
            <DetailRow label="Status"><Badge tone={customer.is_active ? 'success' : 'neutral'}>{customer.is_active ? 'Active' : 'Inactive'}</Badge></DetailRow>
            {customer.notes && <DetailRow label="Notes">{customer.notes}</DetailRow>}
          </dl></CardBody>
        </Card>
        <PortalAccessCard customerId={customer.id} customerActive={customer.is_active} canManage={canManage} />
        </div>
        <Card className="xl:col-span-2">
          <CardHeader title="Delivery addresses" actions={canManage && <Button size="sm" icon={<Plus className="h-4 w-4" />} onClick={() => setAddress(null)}>Add address</Button>} />
          {customer.addresses?.length ? (
            <ul className="divide-y divide-line">
              {customer.addresses.map((a) => (
                <li key={a.id} className="flex items-start gap-3 px-5 py-3.5">
                  <MapPin className="mt-0.5 h-4 w-4 text-ink-faint" />
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-2 font-semibold">{a.label}{a.is_default && <Badge tone="accent"><Star className="h-3 w-3" /> Default</Badge>}</div>
                    <div className="text-sm text-ink-muted">{a.full_address}</div>
                    {(a.contact_name || a.instructions) && <div className="text-xs text-ink-faint">{[a.contact_name, a.contact_phone, a.instructions].filter(Boolean).join(' · ')}</div>}
                  </div>
                  {canManage && <>
                    <Button variant="ghost" size="icon" aria-label="Edit address" onClick={() => setAddress(a)}><Pencil className="h-4 w-4" /></Button>
                    <Button variant="ghost" size="icon" aria-label="Delete address" onClick={() => delAddr.mutate(a.id, { onSuccess: () => toast.success('Address removed'), onError: (e) => toast.apiError(e) })}><Trash2 className="h-4 w-4" /></Button>
                  </>}
                </li>
              ))}
            </ul>
          ) : <EmptyState icon={<MapPin className="h-5 w-5" />} title="No saved addresses" />}
        </Card>
        <Card className="xl:col-span-3">
          <CardHeader title="Recent orders" />
          <DataTable
            columns={[
              { key: 'ref', header: 'Order', cell: (o) => <span className="font-semibold">{o.reference}</span> },
              { key: 'to', header: 'Deliver to', cell: (o) => <span className="text-ink-muted">{o.delivery_address}</span> },
              { key: 'date', header: 'Requested', cell: (o) => formatDate(o.requested_delivery_date) },
              { key: 'status', header: 'Status', cell: (o) => <DomainStatus status={o.status} /> },
            ]}
            rows={orders.data?.data}
            rowKey={(o) => o.id}
            loading={orders.isLoading}
            onRowClick={(o) => navigate(`/app/orders/${o.id}`)}
            empty={<EmptyState title="No orders yet" />}
          />
        </Card>
      </div>
      {editing && <CustomerForm customer={customer} onClose={() => setEditing(false)} />}
      {address !== undefined && <AddressModal address={address} saving={saveAddr.isPending} onClose={() => setAddress(undefined)}
        onSave={(input) => saveAddr.mutateAsync({ ...(address ? { id: address.id } : {}), input })} />}
    </>
  );
}
