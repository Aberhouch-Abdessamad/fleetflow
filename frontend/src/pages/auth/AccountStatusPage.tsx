import { Navigate, useNavigate } from 'react-router';
import { Ban, Clock, XCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { useAuth, useCurrentUser } from '@/auth/AuthProvider';
import { Button } from '@/components/ui/Button';
import { useToast } from '@/components/ui/Toast';
import { homePathFor } from '@/lib/permissions';

/** Shown to users whose company is not (yet) active. */
export default function AccountStatusPage() {
  const user = useCurrentUser();
  const { logout, refresh } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const company = user.company;

  if (!company || company.status === 'ACTIVE' || user.is_super_admin) {
    return <Navigate to={homePathFor(user)} replace />;
  }

  let icon: ReactNode;
  let title: string;
  let body: ReactNode;

  if (company.status === 'PENDING') {
    icon = <Clock className="h-7 w-7 text-accent" />;
    title = 'Registration under review';
    body = (
      <>
        Thanks for registering. <strong className="text-ink">{company.name}</strong> is in the review queue and we'll e-mail you as
        soon as a platform administrator approves it.
      </>
    );
  } else if (company.status === 'REJECTED') {
    icon = <XCircle className="h-7 w-7 text-danger" />;
    title = 'Registration not approved';
    body = (
      <>
        The registration for <strong className="text-ink">{company.name}</strong> was not approved.
        {company.rejection_reason && <span className="mt-3 block rounded-xl bg-surface-sunken p-3 text-left text-ink">{company.rejection_reason}</span>}
      </>
    );
  } else {
    icon = <Ban className="h-7 w-7 text-danger" />;
    title = 'Account suspended';
    body = (
      <>
        Access for <strong className="text-ink">{company.name}</strong> is suspended.
        {company.suspension_reason && <span className="mt-3 block rounded-xl bg-surface-sunken p-3 text-left text-ink">{company.suspension_reason}</span>}
      </>
    );
  }

  return (
    <div className="text-center">
      <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-xl bg-surface-sunken">{icon}</div>
      <h1 className="mt-5 text-xl font-semibold">{title}</h1>
      <p className="mt-3 text-sm leading-relaxed text-ink-muted">{body}</p>

      <div className="mt-8 flex flex-wrap justify-center gap-2">
        <Button
          variant="secondary"
          onClick={() =>
            void refresh().then((u) => {
              if (u && u.company?.status === 'ACTIVE') navigate(homePathFor(u), { replace: true });
              else toast.info('No change yet', 'Your account status has not changed.');
            })
          }
        >
          Check status
        </Button>
        <Button variant="ghost" onClick={() => void logout().then(() => navigate('/login'))}>
          Sign out
        </Button>
      </div>
    </div>
  );
}
