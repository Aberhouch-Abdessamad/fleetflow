import { useMemo, useState } from 'react';
import { Camera, Check, Minus, ShieldAlert, X } from 'lucide-react';
import { useChecklist, useSubmitInspection } from '@/api/execution';
import { Button } from '@/components/ui/Button';
import { Input, Textarea } from '@/components/ui/Form';
import { Spinner } from '@/components/ui/Spinner';
import { EmptyState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { cn } from '@/lib/utils';
import type { Inspection, InspectionType } from '@/types/models';

type Result = 'PASS' | 'FAIL' | 'NOT_APPLICABLE';
interface Answer { result?: Result; comment: string; photos: File[] }

interface Props {
  type: InspectionType;
  tripId?: number;
  vehicleId?: number;
  askOdometer?: boolean;
  minOdometer?: number;
  onDone: (inspection: Inspection) => void;
}

/**
 * Checklist used by drivers (pre/post-trip) and fleet staff (routine).
 * A failed item needs a comment, and a photo when the item is marked so.
 */
export function InspectionChecklist({ type, tripId, vehicleId, askOdometer = false, minOdometer, onDone }: Props) {
  const checklist = useChecklist(tripId ? { tripId, type } : vehicleId ? { vehicleId, type } : null);
  const submit = useSubmitInspection(tripId);
  const toast = useToast();
  const [answers, setAnswers] = useState<Record<number, Answer>>({});
  const [odometer, setOdometer] = useState('');
  const [notes, setNotes] = useState('');
  const [errors, setErrors] = useState<string[]>([]);

  const items = useMemo(() => checklist.data?.items ?? [], [checklist.data]);
  const set = (id: number, patch: Partial<Answer>) => setAnswers((a) => ({ ...a, [id]: { comment: '', photos: [], ...a[id], ...patch } }));
  const answered = items.filter((i) => answers[i.id]?.result).length;
  const criticalFails = items.filter((i) => i.is_critical && answers[i.id]?.result === 'FAIL');

  const problems = items.flatMap((i) => {
    const a = answers[i.id];
    if (a?.result !== 'FAIL') return [];
    return [
      ...(a.comment.trim() ? [] : [`Describe the problem with “${i.label}”`]),
      ...(i.requires_photo_on_fail && a.photos.length === 0 ? [`Add a photo for “${i.label}”`] : []),
    ];
  });

  const send = async () => {
    setErrors([]);
    const form = new FormData();
    form.append('type', type);
    if (vehicleId) form.append('vehicle_id', String(vehicleId));
    if (odometer) form.append('odometer', odometer);
    if (notes) form.append('notes', notes);
    items.forEach((item, n) => {
      const a = answers[item.id];
      form.append(`items[${n}][template_item_id]`, String(item.id));
      form.append(`items[${n}][result]`, a?.result ?? '');
      if (a?.comment) form.append(`items[${n}][comment]`, a.comment);
      a?.photos.forEach((p) => form.append(`items[${n}][photos][]`, p));
    });
    try {
      const inspection = await submit.mutateAsync(form);
      if (inspection.status === 'FAILED') toast.error('Inspection failed', 'A critical item failed. The vehicle is out of service and maintenance has been requested.');
      else if (inspection.status === 'NEEDS_REVIEW') toast.info('Inspection recorded', 'Minor issues were reported to your fleet manager.');
      else toast.success('Inspection passed');
      onDone(inspection);
    } catch (e) {
      setErrors(isApiError(e) ? [e.message, ...Object.values(e.errors).flat()] : ['Submission failed']);
    }
  };

  if (checklist.isLoading) return <div className="flex justify-center py-8"><Spinner /></div>;
  if (!checklist.data) return <EmptyState title="No checklist configured" description="Ask your fleet manager to set up an inspection checklist." />;

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between text-sm">
        <span className="font-semibold">{checklist.data.name}</span>
        <span className="tabular text-ink-muted">{answered}/{items.length} checked</span>
      </div>

      <ul className="space-y-2">
        {items.map((item) => {
          const a = answers[item.id];
          return (
            <li key={item.id} className={cn('rounded-xl border bg-surface p-3', a?.result === 'FAIL' ? 'border-danger/40' : 'border-line')}>
              <div className="flex items-start gap-2">
                <div className="min-w-0 flex-1">
                  <div className="text-sm font-semibold">{item.label}</div>
                  {item.is_critical && <div className="mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold text-danger"><ShieldAlert className="h-3 w-3" /> Critical</div>}
                </div>
                <div className="flex shrink-0 gap-1" role="radiogroup" aria-label={item.label}>
                  {([['PASS', Check, 'bg-success text-white'], ['FAIL', X, 'bg-danger text-white'], ['NOT_APPLICABLE', Minus, 'bg-ink-faint text-white']] as const).map(([value, Icon, on]) => (
                    <button key={value} type="button" role="radio" aria-checked={a?.result === value} aria-label={value === 'NOT_APPLICABLE' ? 'Not applicable' : value === 'PASS' ? 'Pass' : 'Fail'}
                      onClick={() => set(item.id, { result: value })}
                      className={cn('flex h-10 w-10 items-center justify-center rounded-xl border border-line transition', a?.result === value ? on : 'bg-surface text-ink-muted')}>
                      <Icon className="h-5 w-5" />
                    </button>
                  ))}
                </div>
              </div>
              {a?.result === 'FAIL' && (
                <div className="mt-3 space-y-2">
                  <Textarea aria-label="Describe the problem" placeholder="Describe the problem…" className="min-h-16" value={a.comment} onChange={(e) => set(item.id, { comment: e.target.value })} />
                  <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm font-medium">
                    <Camera className="h-4 w-4" /> {a.photos.length ? `${a.photos.length} photo(s)` : item.requires_photo_on_fail ? 'Add photo (required)' : 'Add photo'}
                    <input type="file" accept="image/*" capture="environment" multiple className="sr-only" onChange={(e) => set(item.id, { photos: [...a.photos, ...Array.from(e.target.files ?? [])].slice(0, 5) })} />
                  </label>
                </div>
              )}
            </li>
          );
        })}
      </ul>

      {askOdometer && <Input label="Odometer (km)" type="number" inputMode="numeric" min={minOdometer} value={odometer} onChange={(e) => setOdometer(e.target.value)} />}
      <Textarea label="Notes" value={notes} onChange={(e) => setNotes(e.target.value)} />

      {criticalFails.length > 0 && (
        <div className="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm text-danger">
          Critical failure: the vehicle will be taken out of service and the trip cannot start until it is repaired.
        </div>
      )}
      {(errors.length > 0 || problems.length > 0) && (
        <ul role="alert" className="list-disc rounded-xl border border-warning/30 bg-warning-soft py-2 pl-8 pr-3 text-sm text-warning">
          {[...errors, ...problems].map((p) => <li key={p}>{p}</li>)}
        </ul>
      )}

      <Button size="lg" className="w-full" loading={submit.isPending} disabled={answered < items.length || problems.length > 0} onClick={() => void send()}>
        Submit inspection
      </Button>
    </div>
  );
}
