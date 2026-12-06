import { Loader2 } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Logo } from './Logo';

export function Spinner({ className }: { className?: string }) {
  return <Loader2 className={cn('h-5 w-5 animate-spin text-ink-faint', className)} aria-label="Loading" />;
}

export function FullPageLoader() {
  return (
    <div className="flex min-h-dvh flex-col items-center justify-center gap-5 bg-canvas" role="status" aria-live="polite">
      <Logo />
      <Spinner />
      <span className="sr-only">Loading FleetFlow…</span>
    </div>
  );
}
