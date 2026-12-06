import { useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { Ban, ImagePlus, Pencil, Power, RotateCcw, Trash2, Truck } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useDeleteAttachment, useDeleteVehicle, useFleetOptions, useMileage, useRecordMileage, useUploadVehiclePhoto, useVehicle, useVehiclePhotos, useVehicleStatus } from '@/api/fleet';
import { BlockerList } from '@/components/domain/BlockerList';
import { DocumentsPanel } from '@/components/domain/DocumentsPanel';
import { ProtectedImage } from '@/components/domain/Files';
import { DomainStatus } from '@/components/domain/StatusBadges';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { DataTable } from '@/components/ui/DataTable';
import { Input } from '@/components/ui/Form';
import { DetailRow, Tabs } from '@/components/ui/Misc';
import { KeyFacts, PageHeader } from '@/components/ui/Page';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { useTab } from '@/lib/useTab';
import { formatDate, formatDateTime, humanize } from '@/lib/utils';
import type { Vehicle } from '@/types/models';
import { VehicleForm } from './VehicleForm';
import { VehicleActivity } from './VehicleActivity';

const TABS = ['overview', 'documents', 'photos', 'mileage', 'activity'] as const;

function Photos({ vehicle, canManage }: { vehicle: Vehicle; canManage: boolean }) {
  const { data, isLoading } = useVehiclePhotos(vehicle.id);
  const upload = useUploadVehiclePhoto(vehicle.id);
  const remove = useDeleteAttachment('vehicles');
  const toast = useToast();
  const input = useRef<HTMLInputElement>(null);

  return (
    <Card>
      <CardHeader
        title="Photos"
        actions={canManage && (
          <>
            <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={(e) => {
              const f = e.target.files?.[0];
              if (f) upload.mutate(f, { onSuccess: () => toast.success('Photo added'), onError: (err) => toast.apiError(err) });
              e.target.value = '';
            }} />
            <Button size="sm" icon={<ImagePlus className="h-4 w-4" />} loading={upload.isPending} onClick={() => input.current?.click()}>Add photo</Button>
          </>
        )}
      />
      <CardBody>
        {isLoading ? <CardSkeleton /> : !data?.length ? <EmptyState icon={<Truck className="h-5 w-5" />} title="No photos yet" /> : (
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            {data.map((p) => (
              <figure key={p.id} className="group relative overflow-hidden rounded-xl border border-line">
                <ProtectedImage url={p.url} alt={p.name} className="aspect-[4/3] w-full" />
                {canManage && (
                  <button type="button" aria-label="Remove photo" onClick={() => remove.mutate(p.id, { onError: (e) => toast.apiError(e) })}
                    className="absolute right-2 top-2 rounded-lg bg-surface/90 p-1.5 text-danger opacity-0 shadow transition group-hover:opacity-100 focus:opacity-100">
                    <Trash2 className="h-4 w-4" />
                  </button>
                )}
              </figure>
            ))}
          </div>
        )}
      </CardBody>
    </Card>
  );
}

function Mileage({ vehicle, canManage }: { vehicle: Vehicle; canManage: boolean }) {
  const [page, setPage] = useState(1);
  const q = useMileage(vehicle.id, page);
  const record = useRecordMileage(vehicle.id);
  const toast = useToast();
  const [reading, setReading] = useState('');
  const [error, setError] = useState<string>();

  const submit = async () => {
    setError(undefined);
    try {
      await record.mutateAsync({ reading: Number(reading) });
      setReading('');
      toast.success('Mileage recorded');
    } catch (e) {
      setError(isApiError(e) ? (e.errors.odometer?.[0] ?? e.errors.reading?.[0] ?? e.message) : 'Failed');
    }
  };

  return (
    <Card>
      <CardHeader title="Mileage history" description={`Current: ${vehicle.current_mileage.toLocaleString()} km. Readings can never decrease.`} />
      {canManage && (
        <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
          <Input containerClassName="w-56" label="New odometer reading (km)" type="number" min={vehicle.current_mileage} value={reading} onChange={(e) => setReading(e.target.value)} error={error} />
          <Button onClick={() => void submit()} loading={record.isPending} disabled={!reading}>Record</Button>
        </div>
      )}
      <DataTable
        columns={[
          { key: 'reading', header: 'Reading', cell: (r) => <span className="font-semibold tabular">{r.reading.toLocaleString()} km</span> },
          { key: 'source', header: 'Source', cell: (r) => humanize(r.source.toLowerCase()) },
          { key: 'at', header: 'Recorded', cell: (r) => formatDateTime(r.recorded_at) },
          { key: 'by', header: 'By', cell: (r) => r.recorded_by?.name ?? 'System' },
        ]}
        rows={q.data?.data}
        rowKey={(r) => r.id}
        loading={q.isLoading}
        error={q.error}
        meta={q.data?.meta}
        onPageChange={setPage}
        empty={<EmptyState title="No readings yet" />}
      />
    </Card>
  );
}

type Action = { status: 'AVAILABLE' | 'OUT_OF_SERVICE' | 'INACTIVE'; title: string; description: string; label: string; tone: 'primary' | 'danger'; reason: boolean };

export default function VehicleDetailPage() {
  const id = Number(useParams().id);
  const navigate = useNavigate();
  const { data: vehicle, error, isLoading, refetch } = useVehicle(id);
  const options = useFleetOptions();
  const canManage = usePermission('vehicles.manage');
  const canDocs = usePermission('vehicle_documents.manage');
  const status = useVehicleStatus(id);
  const del = useDeleteVehicle();
  const toast = useToast();
  const [tab, setTab] = useTab(TABS, 'overview');
  const [editing, setEditing] = useState(false);
  const [action, setAction] = useState<Action | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [actionError, setActionError] = useState<string>();

  useEffect(() => setActionError(undefined), [action, deleting]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !vehicle) return <Card><CardSkeleton lines={8} /></Card>;

  const actions: Action[] = [];
  if (vehicle.status === 'INACTIVE') actions.push({ status: 'AVAILABLE', title: 'Activate vehicle?', description: 'The vehicle becomes available for trip assignment.', label: 'Activate', tone: 'primary', reason: false });
  if (vehicle.status === 'OUT_OF_SERVICE') actions.push({ status: 'AVAILABLE', title: 'Return to service?', description: 'The vehicle becomes available for trip assignment again.', label: 'Return to service', tone: 'primary', reason: false });
  if (vehicle.status === 'AVAILABLE') actions.push({ status: 'OUT_OF_SERVICE', title: 'Take out of service?', description: 'The vehicle can no longer be assigned until it is returned to service.', label: 'Out of service', tone: 'danger', reason: true });
  if (vehicle.status === 'AVAILABLE' || vehicle.status === 'OUT_OF_SERVICE') actions.push({ status: 'INACTIVE', title: 'Deactivate vehicle?', description: 'Use this for vehicles that have been sold or retired. History is kept.', label: 'Deactivate', tone: 'danger', reason: false });

  return (
    <>
      <PageHeader
        breadcrumbs={[{ label: 'Vehicles', to: '/app/vehicles' }, { label: vehicle.registration_number }]}
        title={<span className="flex items-center gap-3">{vehicle.registration_number} <DomainStatus status={vehicle.status} /></span>}
        description={`${vehicle.name} · ${vehicle.brand} ${vehicle.model} (${vehicle.manufacturing_year})`}
        actions={canManage && (
          <>
            {actions.map((a) => (
              <Button key={a.label} variant={a.tone === 'danger' ? 'danger-soft' : 'primary'} icon={a.status === 'AVAILABLE' ? (vehicle.status === 'INACTIVE' ? <Power className="h-4 w-4" /> : <RotateCcw className="h-4 w-4" />) : <Ban className="h-4 w-4" />} onClick={() => setAction(a)}>
                {a.label}
              </Button>
            ))}
            <Button variant="secondary" icon={<Pencil className="h-4 w-4" />} onClick={() => setEditing(true)}>Edit</Button>
            <Button variant="ghost" size="icon" aria-label="Delete vehicle" onClick={() => setDeleting(true)}><Trash2 className="h-4 w-4" /></Button>
          </>
        )}
      />

      <KeyFacts items={[
        { label: 'Mileage', value: `${vehicle.current_mileage.toLocaleString()} km` },
        { label: 'Category', value: vehicle.category?.name ?? '—', hint: vehicle.category?.license_category ? `Licence ${vehicle.category.license_category}` : undefined },
        { label: 'Capacity', value: `${vehicle.capacity_kg.toLocaleString()} kg`, hint: vehicle.tank_capacity_l ? `Tank ${vehicle.tank_capacity_l} L` : humanize(vehicle.fuel_type.toLowerCase()) },
        { label: 'Branch', value: vehicle.branch?.name ?? '—' },
        { label: 'Insurance until', value: formatDate(vehicle.insurance_expiry ?? null) },
        { label: 'Technical inspection', value: formatDate(vehicle.technical_inspection_expiry ?? null) },
      ]} />

      <Tabs variant="underline" className="mb-6" value={tab} onChange={setTab} items={TABS.map((t) => ({ value: t, label: humanize(t) }))} />

      {tab === 'overview' && (
        <div className="grid items-start gap-6 xl:grid-cols-3">
          <Card className="xl:col-span-2">
            <CardHeader title="Vehicle details" />
            <CardBody className="py-1">
              <dl className="grid divide-y divide-line md:grid-cols-2 md:divide-y-0">
                <div className="divide-y divide-line md:pr-6">
                  <DetailRow label="Category">{vehicle.category?.name ?? '—'}{vehicle.category?.license_category && <span className="text-ink-faint"> · licence {vehicle.category.license_category}</span>}</DetailRow>
                  <DetailRow label="VIN">{vehicle.vin ?? '—'}</DetailRow>
                  <DetailRow label="Fuel">{humanize(vehicle.fuel_type.toLowerCase())}</DetailRow>
                  <DetailRow label="Capacity">{vehicle.capacity_kg.toLocaleString()} kg{vehicle.capacity_volume_m3 !== null && ` · ${vehicle.capacity_volume_m3} m³`}</DetailRow>
                  <DetailRow label="Mileage">{vehicle.current_mileage.toLocaleString()} km</DetailRow>
                </div>
                <div className="divide-y divide-line md:pl-6">
                  <DetailRow label="Branch">{vehicle.branch?.name ?? '—'}</DetailRow>
                  <DetailRow label="Purchased">{formatDate(vehicle.purchase_date)}</DetailRow>
                  <DetailRow label="Insurance">{formatDate(vehicle.insurance_expiry)}</DetailRow>
                  <DetailRow label="Registration">{formatDate(vehicle.registration_expiry)}</DetailRow>
                  <DetailRow label="Tech. inspection">{formatDate(vehicle.technical_inspection_expiry)}</DetailRow>
                </div>
              </dl>
              {vehicle.notes && <p className="border-t border-line py-3 text-sm text-ink-muted">{vehicle.notes}</p>}
            </CardBody>
          </Card>
          <div className="space-y-4">
            <BlockerList blockers={vehicle.blockers} title="Cannot be assigned to trips" readyText="Ready to be assigned to trips" />
          </div>
        </div>
      )}
      {tab === 'documents' && <DocumentsPanel owner="vehicles" ownerId={vehicle.id} types={options.data?.vehicle_document_types ?? []} canManage={canDocs} />}
      {tab === 'photos' && <Photos vehicle={vehicle} canManage={canManage} />}
      {tab === 'mileage' && <Mileage vehicle={vehicle} canManage={canManage} />}
      {tab === 'activity' && <VehicleActivity vehicle={vehicle} />}

      {editing && <VehicleForm vehicle={vehicle} onClose={() => setEditing(false)} />}

      {action && (
        <ConfirmDialog
          open
          onClose={() => setAction(null)}
          title={action.title}
          description={action.description}
          confirmLabel={action.label}
          tone={action.tone}
          loading={status.isPending}
          error={actionError}
          {...(action.reason ? { reason: { label: 'Reason', minLength: 3 } } : {})}
          onConfirm={async (reason) => {
            try {
              await status.mutateAsync({ status: action.status, ...(reason ? { reason } : {}) });
              toast.success('Status updated');
              setAction(null);
            } catch (e) {
              setActionError(isApiError(e) ? [e.message, ...(e.errors.status ?? [])].join(' — ') : 'Failed');
            }
          }}
        />
      )}

      <ConfirmDialog
        open={deleting}
        onClose={() => setDeleting(false)}
        title={`Delete ${vehicle.registration_number}?`}
        description="Only vehicles without any trip history can be deleted. Otherwise deactivate the vehicle."
        confirmLabel="Delete vehicle"
        tone="danger"
        loading={del.isPending}
        error={actionError}
        onConfirm={async () => {
          try {
            await del.mutateAsync(vehicle.id);
            toast.success('Vehicle deleted');
            navigate('/app/vehicles');
          } catch (e) {
            setActionError(isApiError(e) ? e.message : 'Failed');
          }
        }}
      />
    </>
  );
}
