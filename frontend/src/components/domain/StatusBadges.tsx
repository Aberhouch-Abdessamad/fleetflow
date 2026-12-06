import { Badge, type Tone } from '@/components/ui/Badge';
import { humanize } from '@/lib/utils';

// Few colours, consistent meaning:
//   neutral = not started / inactive · info = under way · success = done / OK
//   warning = needs attention · danger = failed / blocked
const TONES: Record<string, Tone> = {
  // Vehicles / drivers
  AVAILABLE: 'success',
  ASSIGNED: 'info',
  ON_TRIP: 'info',
  ON_DUTY: 'info',
  MAINTENANCE: 'warning',
  OUT_OF_SERVICE: 'danger',
  ON_LEAVE: 'neutral',
  SUSPENDED: 'danger',
  INACTIVE: 'neutral',
  // Documents
  VALID: 'success',
  VERIFIED: 'success',
  EXPIRING_SOON: 'warning',
  EXPIRED: 'danger',
  PENDING_VERIFICATION: 'warning',
  REJECTED: 'danger',
  // Orders & trips
  PENDING: 'warning',
  CONFIRMED: 'neutral',
  PICKED_UP: 'info',
  IN_TRANSIT: 'info',
  OUT_FOR_DELIVERY: 'info',
  DELIVERED: 'success',
  FAILED: 'danger',
  RETURNED: 'warning',
  CANCELLED: 'neutral',
  DRAFT: 'neutral',
  SCHEDULED: 'neutral',
  ACCEPTED: 'info',
  IN_PROGRESS: 'info',
  DELAYED: 'warning',
  COMPLETED: 'success',
  SUPERSEDED: 'neutral',
  ARRIVED: 'info',
  SKIPPED: 'neutral',
  // Priority
  LOW: 'neutral',
  NORMAL: 'neutral',
  HIGH: 'warning',
  URGENT: 'danger',
};

/** Hex colours for calendars and maps (same meaning as the badges). */
export const STATUS_COLORS: Record<string, string> = {
  DRAFT: '#9ca3af',
  SCHEDULED: '#6b7280',
  ASSIGNED: '#2563eb',
  ACCEPTED: '#2563eb',
  REJECTED: '#dc2626',
  IN_PROGRESS: '#2563eb',
  DELAYED: '#d97706',
  COMPLETED: '#16a34a',
  FAILED: '#dc2626',
  CANCELLED: '#9ca3af',
};

/** Generic status pill for any domain status; tones can be extended per module. */
export function DomainStatus({ status, tones }: { status: string; tones?: Record<string, Tone> }) {
  const tone = tones?.[status] ?? TONES[status] ?? 'neutral';
  return (
    <Badge tone={tone} dot>
      {humanize(status.toLowerCase())}
    </Badge>
  );
}

export function registerTones(extra: Record<string, Tone>) {
  Object.assign(TONES, extra);
}
