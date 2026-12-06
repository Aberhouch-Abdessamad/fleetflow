import type { ReactNode } from 'react';
import { AlertTriangle, Inbox, ShieldOff } from 'lucide-react';
import { isApiError } from '@/lib/api';
import { cn } from '@/lib/utils';
import { Button } from './Button';

interface StateProps {
  icon?: ReactNode;
  title: ReactNode;
  description?: ReactNode;
  action?: ReactNode;
  className?: string;
}

function StateBlock({ icon, title, description, action, className }: StateProps) {
  return (
    <div className={cn('flex flex-col items-center justify-center px-6 py-12 text-center', className)}>
      {icon && <div className="mb-3 flex h-10 w-10 items-center justify-center rounded-full bg-surface-sunken text-ink-faint">{icon}</div>}
      <h3 className="text-sm font-semibold text-ink">{title}</h3>
      {description && <p className="mt-1 max-w-sm text-sm text-ink-muted">{description}</p>}
      {action && <div className="mt-5">{action}</div>}
    </div>
  );
}

export function EmptyState(props: Omit<StateProps, 'icon'> & { icon?: ReactNode }) {
  return <StateBlock icon={props.icon ?? <Inbox className="h-5 w-5" />} {...props} />;
}

export function ErrorState({ error, onRetry, className }: { error: unknown; onRetry?: () => void; className?: string }) {
  const message = isApiError(error) ? error.message : 'An unexpected error occurred.';
  return (
    <StateBlock
      className={className}
      icon={<AlertTriangle className="h-5 w-5 text-danger" />}
      title="We couldn't load this"
      description={message}
      action={onRetry && (
        <Button variant="secondary" size="sm" onClick={onRetry}>
          Try again
        </Button>
      )}
    />
  );
}

export function ForbiddenState() {
  return (
    <StateBlock
      icon={<ShieldOff className="h-5 w-5" />}
      title="You don't have access to this page"
      description="Ask your company administrator if you need access to this module."
    />
  );
}
