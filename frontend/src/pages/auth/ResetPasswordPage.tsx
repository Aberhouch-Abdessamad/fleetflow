import { Link, useNavigate, useSearchParams } from 'react-router';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useResetPassword } from '@/api/auth';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Form';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors, PASSWORD_HINT, passwordRegex } from '@/lib/forms';

const schema = z
  .object({
    password: z.string().regex(passwordRegex, PASSWORD_HINT),
    password_confirmation: z.string(),
  })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' });

export default function ResetPasswordPage() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const email = params.get('email') ?? '';
  const isInvite = params.get('invite') === '1';
  const reset = useResetPassword();
  const toast = useToast();
  const navigate = useNavigate();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<z.infer<typeof schema>>({ resolver: zodResolver(schema) });

  if (!token || !email) {
    return (
      <div className="text-center">
        <h1 className="text-xl font-semibold">Invalid link</h1>
        <p className="mt-2 text-sm text-ink-muted">This password link is incomplete. Request a new one.</p>
        <Link to="/forgot-password" className="mt-6 inline-block text-sm font-semibold text-brand hover:underline">
          Request a new link
        </Link>
      </div>
    );
  }

  const onSubmit = handleSubmit(async (values) => {
    try {
      const res = await reset.mutateAsync({ token, email, ...values });
      toast.success(res.message);
      navigate('/login', { replace: true });
    } catch (e) {
      // Token errors are reported on "email" by Laravel's password broker.
      if (!applyApiErrors(e, setError, ['password', 'password_confirmation'])) toast.apiError(e, 'This link is invalid or has expired.');
    }
  });

  return (
    <div>
      <h1 className="text-2xl font-semibold">{isInvite ? 'Set up your account' : 'Choose a new password'}</h1>
      <p className="mt-2 text-sm text-ink-muted">
        {isInvite ? 'Choose a password to activate your FleetFlow account for ' : 'Setting a new password for '}
        <strong className="text-ink">{email}</strong>.
      </p>
      <form onSubmit={onSubmit} className="mt-8 space-y-5" noValidate>
        <Input label="New password" type="password" autoComplete="new-password" hint={PASSWORD_HINT} error={errors.password?.message} {...register('password')} />
        <Input label="Confirm password" type="password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
        <Button type="submit" size="lg" className="w-full" loading={reset.isPending}>
          {isInvite ? 'Activate account' : 'Update password'}
        </Button>
      </form>
    </div>
  );
}
