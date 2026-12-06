import { useState } from 'react';
import { MapPin, Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { useDeletePortalAddress, usePortalAddresses, useSavePortalAddress } from '@/api/portal';
import { AddressModal } from '@/components/domain/AddressModal';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import type { CustomerAddress } from '@/types/models';

export default function PortalAddressesPage() {
  const { data, error, isLoading, refetch } = usePortalAddresses();
  const save = useSavePortalAddress();
  const del = useDeletePortalAddress();
  const toast = useToast();
  const [editing, setEditing] = useState<CustomerAddress | null | undefined>(undefined);
  const [removing, setRemoving] = useState<CustomerAddress | null>(null);

  return (
    <>
      <PageHeader title="Addresses" description="Places you send from or deliver to often. Pick them in one click when ordering."
        actions={<Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>Add address</Button>} />
      <Card>
        {error ? <ErrorState error={error} onRetry={() => void refetch()} /> : isLoading ? <CardSkeleton lines={4} /> : !data?.length ? (
          <EmptyState icon={<MapPin className="h-5 w-5" />} title="No saved addresses" description="Your default address is used as the collection point for new orders."
            action={<Button icon={<Plus className="h-4 w-4" />} onClick={() => setEditing(null)}>Add address</Button>} />
        ) : (
          <ul className="divide-y divide-line">
            {data.map((a) => (
              <li key={a.id} className="flex items-start gap-3 px-5 py-4">
                <MapPin className={a.latitude !== null ? 'mt-0.5 h-4 w-4 shrink-0 text-brand' : 'mt-0.5 h-4 w-4 shrink-0 text-ink-faint'} />
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2 font-medium text-ink">{a.label}{a.is_default && <Badge tone="accent"><Star className="h-3 w-3" /> Default</Badge>}</div>
                  <div className="text-sm text-ink-muted">{a.full_address}</div>
                  {(a.contact_name || a.contact_phone || a.instructions) && <div className="text-xs text-ink-faint">{[a.contact_name, a.contact_phone, a.instructions].filter(Boolean).join(' · ')}</div>}
                  {a.latitude === null && <div className="mt-0.5 text-xs text-ink-faint">Not pinned on the map</div>}
                </div>
                <Button variant="ghost" size="icon" aria-label={`Edit ${a.label}`} onClick={() => setEditing(a)}><Pencil className="h-4 w-4" /></Button>
                <Button variant="ghost" size="icon" aria-label={`Delete ${a.label}`} onClick={() => setRemoving(a)}><Trash2 className="h-4 w-4" /></Button>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {editing !== undefined && <AddressModal address={editing} saving={save.isPending} onClose={() => setEditing(undefined)}
        onSave={(input) => save.mutateAsync({ ...(editing ? { id: editing.id } : {}), input })} />}
      <ConfirmDialog open={removing !== null} onClose={() => setRemoving(null)} tone="danger" loading={del.isPending}
        title={`Delete ${removing?.label ?? 'address'}?`} description="Orders already placed keep their address." confirmLabel="Delete"
        onConfirm={() => { if (removing) del.mutate(removing.id, { onSuccess: () => { toast.success('Address deleted'); setRemoving(null); }, onError: (e) => toast.apiError(e) }); }} />
    </>
  );
}
