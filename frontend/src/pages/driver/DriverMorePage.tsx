import { Link } from 'react-router';
import { AlertTriangle, ChevronRight, ClipboardCheck, Receipt, UserRound } from 'lucide-react';

const LINKS = [
  { to: '/driver/inspections', label: 'My inspections', hint: 'Pre- and post-trip checks', icon: ClipboardCheck },
  { to: '/driver/incidents', label: 'Incidents', hint: 'Report breakdowns, damage and delays', icon: AlertTriangle },
  { to: '/driver/expenses', label: 'Expenses', hint: 'Tolls, parking and other costs', icon: Receipt },
  { to: '/driver/profile', label: 'Profile', hint: 'Account and password', icon: UserRound },
];

export default function DriverMorePage() {
  return (
    <div className="space-y-4">
      <h1 className="text-xl font-semibold">More</h1>
      <ul className="divide-y divide-line overflow-hidden rounded-xl border border-line bg-surface">
        {LINKS.map((l) => (
          <li key={l.to}>
            <Link to={l.to} className="flex items-center gap-3 px-4 py-4 hover:bg-surface-muted">
              <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-surface-sunken text-ink-muted"><l.icon className="h-5 w-5" /></span>
              <span className="flex-1"><span className="block font-semibold">{l.label}</span><span className="text-sm text-ink-muted">{l.hint}</span></span>
              <ChevronRight className="h-4 w-4 text-ink-faint" />
            </Link>
          </li>
        ))}
      </ul>
    </div>
  );
}
