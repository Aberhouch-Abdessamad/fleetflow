import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { AlertCircle, Mail } from 'lucide-react';
import { useAuth } from '@/auth/AuthProvider';
import { Button } from '@/components/ui/Button';
import { Input, PasswordInput } from '@/components/ui/Form';
import { isApiError } from '@/lib/api';
import { applyApiErrors } from '@/lib/forms';
import { homePathFor } from '@/lib/permissions';

const schema = z.object({
  email: z.string().trim().min(1, 'Enter your email address').email('Enter a valid email address'),
  password: z.string().min(1, 'Enter your password'),
});
type FormValues = z.infer<typeof schema>;

export default function LoginPage() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [formError, setFormError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({ resolver: zodResolver(schema) });

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null);
    try {
      const user = await login(values.email, values.password);
      const from = (location.state as { from?: string } | null)?.from;
      navigate(from && from !== '/' ? from : homePathFor(user), { replace: true });
    } catch (e) {
      if (!applyApiErrors(e, setError, ['email', 'password'])) {
        setFormError(isApiError(e) ? e.message : 'Unable to sign in. Check your connection and try again.');
      }
    }
  });

  return (
    <div className="mx-auto w-full max-w-[400px]">
      <h1 className="text-2xl font-semibold text-ink">Sign in</h1>
      <p className="mt-1.5 text-sm text-ink-muted">Welcome back. Enter your details to continue.</p>

      <form onSubmit={onSubmit} className="mt-8 space-y-4" noValidate>
        {formError && (
          <div role="alert" className="flex items-start gap-2.5 rounded-lg border border-danger/25 bg-danger-soft px-3.5 py-3 text-sm text-danger">
            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
            <span>{formError}</span>
          </div>
        )}

        <Input
          label="Email"
          type="email"
          autoComplete="email"
          autoFocus
          placeholder="you@company.com"
          leading={<Mail className="h-4 w-4" />}
          error={errors.email?.message}
          {...register('email')}
        />

        <div>
          <div className="mb-1.5 flex items-center justify-between">
            <label htmlFor="login-password" className="text-[13px] font-medium text-ink">Password</label>
            <Link to="/forgot-password" className="text-[13px] font-medium text-brand hover:underline">Forgot password?</Link>
          </div>
          <PasswordInput id="login-password" autoComplete="current-password" placeholder="Your password" error={errors.password?.message} {...register('password')} />
        </div>

        <Button type="submit" size="lg" className="w-full" loading={isSubmitting}>
          {isSubmitting ? 'Signing in…' : 'Sign in'}
        </Button>
      </form>

      <div className="my-8 flex items-center gap-3 text-xs text-ink-faint">
        <span className="h-px flex-1 bg-line" /> New to FleetFlow? <span className="h-px flex-1 bg-line" />
      </div>

      <Link to="/register" className="flex h-11 w-full items-center justify-center rounded-lg border border-line-strong bg-surface text-sm font-medium text-ink transition-colors hover:bg-surface-sunken">
        Register your company
      </Link>
      <p className="mt-3 text-center text-xs text-ink-faint">Drivers and staff: ask your company administrator for an invitation.</p>
    </div>
  );
}
