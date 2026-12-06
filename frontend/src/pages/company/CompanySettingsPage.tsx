import { useEffect, useState } from 'react';
import { usePermission } from '@/auth/usePermission';
import { useAuth } from '@/auth/AuthProvider';
import { useCompanySettings, useSettingsOptions, useUpdateCompanySettings } from '@/api/company';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardHeader } from '@/components/ui/Card';
import { Input, Select, Switch } from '@/components/ui/Form';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { cn, humanize } from '@/lib/utils';
import type { CompanySettings, Weekday } from '@/types/models';

const CURRENCIES = ['MAD', 'EUR', 'USD', 'GBP', 'AED', 'SAR', 'XOF', 'DZD', 'TND', 'EGP', 'NGN', 'KES', 'ZAR', 'CAD', 'CHF'];

/**
 * One editable copy of the settings; each card saves only its own keys, so
 * partial updates never overwrite another section.
 */
export default function CompanySettingsPage() {
  const { data, error, isLoading, refetch } = useCompanySettings();
  const options = useSettingsOptions();
  const canEdit = usePermission('company.settings.update');
  const update = useUpdateCompanySettings();
  const { refresh } = useAuth();
  const toast = useToast();
  const [draft, setDraft] = useState<CompanySettings | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState<string | null>(null);

  useEffect(() => {
    if (data) setDraft(structuredClone(data));
  }, [data]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !draft || !data) return <Card><CardSkeleton lines={10} /></Card>;

  const set = <K extends keyof CompanySettings>(key: K, value: CompanySettings[K]) => setDraft((d) => (d ? { ...d, [key]: value } : d));
  const err = (key: string) => errors[key]?.[0] ?? Object.entries(errors).find(([k]) => k.startsWith(`${key}.`))?.[1][0];

  const save = async (section: string, keys: (keyof CompanySettings)[]) => {
    const payload = Object.fromEntries(keys.map((k) => [k, draft[k]])) as Partial<CompanySettings>;
    setSaving(section);
    setErrors({});
    try {
      await update.mutateAsync(payload);
      if (keys.some((k) => ['timezone', 'currency', 'distance_unit'].includes(k))) await refresh();
      toast.success('Settings saved');
    } catch (e) {
      if (isApiError(e)) setErrors(e.errors);
      toast.apiError(e, 'Settings could not be saved');
    } finally {
      setSaving(null);
    }
  };

  const changed = (keys: (keyof CompanySettings)[]) => keys.some((k) => JSON.stringify(draft[k]) !== JSON.stringify(data[k]));

  const SaveBar = ({ section, keys }: { section: string; keys: (keyof CompanySettings)[] }) =>
    canEdit ? (
      <div className="flex justify-end gap-2 border-t border-line bg-surface-muted px-5 py-3 rounded-b-[var(--radius-card)]">
        <Button
          variant="secondary"
          size="sm"
          disabled={!changed(keys) || saving !== null}
          onClick={() => setDraft((d) => (d ? { ...d, ...Object.fromEntries(keys.map((k) => [k, structuredClone(data[k])])) } : d))}
        >
          Discard
        </Button>
        <Button size="sm" disabled={!changed(keys)} loading={saving === section} onClick={() => void save(section, keys)}>
          Save
        </Button>
      </div>
    ) : null;

  const days = options.data?.days ?? (Object.keys(draft.working_hours) as Weekday[]);
  const timezones = options.data?.timezones ?? [draft.timezone];

  return (
    <fieldset disabled={!canEdit} className="grid min-w-0 items-start gap-6 xl:grid-cols-2">
      <Card>
        <CardHeader title="Regional" description="Used for dates, schedules and financial amounts." />
        <CardBody className="grid gap-4 sm:grid-cols-2">
          <Select
            containerClassName="sm:col-span-2"
            label="Timezone"
            options={timezones.map((t) => ({ value: t, label: t.replace(/_/g, ' ') }))}
            value={draft.timezone}
            onChange={(e) => set('timezone', e.target.value)}
            error={err('timezone')}
          />
          <Select
            label="Currency"
            options={Array.from(new Set([draft.currency, ...CURRENCIES])).map((c) => ({ value: c, label: c }))}
            value={draft.currency}
            onChange={(e) => set('currency', e.target.value)}
            error={err('currency')}
            hint="Changing the currency does not convert existing amounts."
          />
          <Select
            label="Distance unit"
            options={[{ value: 'km', label: 'Kilometres' }, { value: 'mi', label: 'Miles' }]}
            value={draft.distance_unit}
            onChange={(e) => set('distance_unit', e.target.value as 'km' | 'mi')}
            error={err('distance_unit')}
          />
        </CardBody>
        <SaveBar section="regional" keys={['timezone', 'currency', 'distance_unit']} />
      </Card>

      <Card>
        <CardHeader title="Working hours" description="Used when scheduling trips and maintenance." />
        <CardBody className="space-y-2">
          {days.map((day) => {
            const wh = draft.working_hours[day];
            if (!wh) return null;
            const setDay = (patch: Partial<typeof wh>) => set('working_hours', { ...draft.working_hours, [day]: { ...wh, ...patch } });
            return (
              <div key={day} className="grid grid-cols-[110px_1fr] items-center gap-3 sm:grid-cols-[130px_auto_1fr]">
                <Switch checked={wh.enabled} onChange={(v) => setDay({ enabled: v })} label={humanize(day)} />
                <div className={cn('col-span-2 flex items-center gap-2 sm:col-span-1', !wh.enabled && 'opacity-40')}>
                  <Input type="time" aria-label={`${day} start`} value={wh.start} disabled={!wh.enabled || !canEdit} onChange={(e) => setDay({ start: e.target.value })} containerClassName="w-32" />
                  <span className="text-ink-faint">–</span>
                  <Input type="time" aria-label={`${day} end`} value={wh.end} disabled={!wh.enabled || !canEdit} onChange={(e) => setDay({ end: e.target.value })} containerClassName="w-32" />
                </div>
                {err(`working_hours.${day}`) && <p className="col-span-full text-xs text-danger">{err(`working_hours.${day}`)}</p>}
              </div>
            );
          })}
        </CardBody>
        <SaveBar section="hours" keys={['working_hours']} />
      </Card>

      <Card>
        <CardHeader title="Fleet & operations" description="Rules enforced when assigning vehicles and drivers to trips." />
        <CardBody className="space-y-5">
          <div>
            <span className="text-[13px] font-semibold text-ink">Fuel types in use</span>
            <div className="mt-2 flex flex-wrap gap-2">
              {(options.data?.fuel_types ?? draft.fuel_types).map((f) => {
                const on = draft.fuel_types.includes(f);
                return (
                  <button
                    key={f}
                    type="button"
                    aria-pressed={on}
                    onClick={() => set('fuel_types', on ? draft.fuel_types.filter((x) => x !== f) : [...draft.fuel_types, f])}
                    className={cn(
                      'rounded-full border px-3 py-1 text-xs font-semibold transition',
                      on ? 'border-brand bg-brand text-brand-ink' : 'border-line-strong text-ink-muted hover:border-accent',
                    )}
                  >
                    {humanize(f.toLowerCase())}
                  </button>
                );
              })}
            </div>
            {err('fuel_types') && <p className="mt-1 text-xs text-danger">{err('fuel_types')}</p>}
          </div>
          <Switch
            checked={draft.block_assignment_on_expired_documents}
            onChange={(v) => set('block_assignment_on_expired_documents', v)}
            label="Block assignment on expired documents"
            description="Vehicles or drivers with expired mandatory documents can't be assigned to trips."
          />
          <Switch
            checked={draft.require_pre_trip_inspection}
            onChange={(v) => set('require_pre_trip_inspection', v)}
            label="Require pre-trip inspection"
            description="Drivers must pass a pre-trip inspection before starting a trip."
          />
          <Switch
            checked={draft.allow_order_split}
            onChange={(v) => set('allow_order_split', v)}
            label="Allow splitting orders across trips"
            description="When off, every order is delivered by a single trip."
          />
        </CardBody>
        <SaveBar section="operations" keys={['fuel_types', 'block_assignment_on_expired_documents', 'require_pre_trip_inspection', 'allow_order_split']} />
      </Card>

      <Card>
        <CardHeader title="Maintenance & documents" description="When reminders are sent and what they block." />
        <CardBody className="grid gap-4 sm:grid-cols-2">
          <Input
            label="Maintenance reminder (days before)"
            type="number"
            min={0}
            max={365}
            value={draft.maintenance_rules.reminder_days_before}
            onChange={(e) => set('maintenance_rules', { ...draft.maintenance_rules, reminder_days_before: Number(e.target.value) })}
            error={err('maintenance_rules.reminder_days_before')}
          />
          <Input
            label={`Maintenance reminder (${draft.distance_unit} before)`}
            type="number"
            min={0}
            max={100000}
            value={draft.maintenance_rules.reminder_km_before}
            onChange={(e) => set('maintenance_rules', { ...draft.maintenance_rules, reminder_km_before: Number(e.target.value) })}
            error={err('maintenance_rules.reminder_km_before')}
          />
          <div className="sm:col-span-2">
            <Switch
              checked={draft.maintenance_rules.block_assignment_when_overdue}
              onChange={(v) => set('maintenance_rules', { ...draft.maintenance_rules, block_assignment_when_overdue: v })}
              label="Block assignment when maintenance is overdue"
            />
          </div>
          <Input
            containerClassName="sm:col-span-2"
            label="Document expiry reminders (days before)"
            hint="Comma-separated, e.g. 30, 14, 7"
            defaultValue={draft.document_reminder_days.join(', ')}
            key={data.updated_at ?? 'doc-days'}
            onChange={(e) =>
              set(
                'document_reminder_days',
                e.target.value
                  .split(',')
                  .map((s) => Number(s.trim()))
                  .filter((n) => Number.isInteger(n) && n > 0),
              )
            }
            error={err('document_reminder_days')}
          />
        </CardBody>
        <SaveBar section="maintenance" keys={['maintenance_rules', 'document_reminder_days']} />
      </Card>

      <Card>
        <CardHeader title="GPS tracking" description="Thresholds used for live tracking alerts." />
        <CardBody className="grid gap-4 sm:grid-cols-2">
          {([
            ['speed_limit_kmh', 'Speed alert above (km/h)', 10, 250],
            ['signal_loss_minutes', 'Signal-loss alert after (minutes)', 1, 240],
            ['unexpected_stop_minutes', 'Unexpected stop after (minutes)', 1, 480],
            ['route_deviation_meters', 'Route deviation beyond (metres)', 100, 50000],
            ['min_update_interval_seconds', 'Driver location interval (seconds)', 5, 600],
          ] as const).map(([key, label, min, max]) => (
            <Input
              key={key}
              label={label}
              type="number"
              min={min}
              max={max}
              value={draft.tracking[key]}
              onChange={(e) => set('tracking', { ...draft.tracking, [key]: Number(e.target.value) })}
              error={err(`tracking.${key}`)}
            />
          ))}
          <div className="sm:col-span-2">
            <Switch
              checked={draft.tracking.demo_mode}
              onChange={(v) => set('tracking', { ...draft.tracking, demo_mode: v })}
              label="Demonstration mode"
              description="Allows dispatchers to generate clearly labelled simulated positions when no real GPS data is available. Never mixed with live data."
            />
          </div>
        </CardBody>
        <SaveBar section="tracking" keys={['tracking']} />
      </Card>

      <Card className="xl:col-span-2">
        <CardHeader title="Notification defaults" description="Company-wide channels per event. Users can switch off channels for themselves, but cannot enable channels you disable here." />
        <CardBody className="overflow-x-auto p-0">
          <table className="w-full min-w-[520px] text-sm">
            <thead>
              <tr className="border-b border-line bg-surface-muted text-left text-xs font-medium text-ink-muted">
                <th className="px-5 py-2.5">Event</th>
                <th className="w-24 px-5 py-2.5 text-center">In-app</th>
                <th className="w-24 px-5 py-2.5 text-center">Email</th>
                <th className="w-24 px-5 py-2.5 text-center">SMS</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {(options.data?.notification_events ?? Object.keys(draft.notification_preferences).map((v) => ({ value: v, label: humanize(v) }))).map(({ value: event, label }) => {
                const pref = draft.notification_preferences[event] ?? { in_app: true, email: false, sms: false };
                return (
                  <tr key={event}>
                    <td className="px-5 py-3 font-medium">{label}</td>
                    {(['in_app', 'email', 'sms'] as const).map((channel) => (
                      <td key={channel} className="px-5 py-3 text-center">
                        <input
                          type="checkbox"
                          aria-label={`${label} — ${channel}`}
                          className="h-4 w-4 accent-[var(--brand)]"
                          checked={Boolean(pref[channel])}
                          onChange={(e) => set('notification_preferences', { ...draft.notification_preferences, [event]: { ...pref, [channel]: e.target.checked } })}
                        />
                      </td>
                    ))}
                  </tr>
                );
              })}
            </tbody>
          </table>
        </CardBody>
        <SaveBar section="notifications" keys={['notification_preferences']} />
      </Card>
    </fieldset>
  );
}
