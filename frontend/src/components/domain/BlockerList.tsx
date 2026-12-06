import { CheckCircle2, ShieldAlert } from 'lucide-react';

/** Eligibility blockers returned by the API (empty = ready). */
export function BlockerList({ blockers, readyText, title }: { blockers: string[] | undefined; readyText: string; title: string }) {
  if (!blockers) return null;
  if (blockers.length === 0) {
    return (
      <div className="flex items-center gap-2 rounded-xl border border-success/25 bg-success-soft px-4 py-3 text-sm font-medium text-success">
        <CheckCircle2 className="h-4 w-4" /> {readyText}
      </div>
    );
  }
  return (
    <div className="rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 text-sm text-warning">
      <div className="mb-1 flex items-center gap-2 font-semibold"><ShieldAlert className="h-4 w-4" /> {title}</div>
      <ul className="ml-6 list-disc space-y-0.5">
        {blockers.map((b) => <li key={b}>{b}</li>)}
      </ul>
    </div>
  );
}
