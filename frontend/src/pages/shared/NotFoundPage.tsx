import { Link } from 'react-router';
import { Compass } from 'lucide-react';
import { Button } from '@/components/ui/Button';

export default function NotFoundPage() {
  return (
    <div className="flex min-h-[60dvh] flex-col items-center justify-center text-center">
      <div className="flex h-14 w-14 items-center justify-center rounded-xl bg-accent-soft text-accent">
        <Compass className="h-7 w-7" />
      </div>
      <h1 className="mt-5 text-xl font-semibold">Off the map</h1>
      <p className="mt-2 max-w-sm text-sm text-ink-muted">This page doesn't exist or has moved.</p>
      <Link to="/" className="mt-6">
        <Button>Back to safety</Button>
      </Link>
    </div>
  );
}
