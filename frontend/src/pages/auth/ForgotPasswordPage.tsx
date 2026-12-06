import { Link } from 'react-router';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { MailCheck } from 'lucide-react';
import { useForgotPassword } from '@/api/auth';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Form';
import { applyApiErrors } from '@/lib/forms';
import { useToast } from '@/components/ui/Toast';

const schema = z.object({ email: z.string().trim().email('Enter a valid email address') });

export default function ForgotPasswordPage() {
  const forgot = useForgotPassword();
  const toast = useToast();
  const { register, handleSubmit, setError, formState: { errors } } = useForm<z.infer<typeof schema>>({ resolver: zodResolver(schema) });

  const onSubmit = handleSubmit(async ({ email }) => {
    try {
      await forgot.mutateAsync(email);
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  if (forgot.isSuccess) {
    return (
      <div className="text-center">
        <MailCheck className="mx-auto h-12 w-12 text-success" />
        <h1 className="mt-5 text-xl font-semibold">Check your inbox</h1>
        <p className="mt-2 text-sm text-ink-muted">{forgot.data.message}</p>
        <Link to="/login" className="mt-6 inline-block text-sm font-semibold text-brand hover:underline">
          Back to sign in
        </Link>
      </div>
    );
  }

  return (
    <div>
      <h1 className="text-2xl font-semibold">Reset your password</h1>
      <p className="mt-2 text-sm text-ink-muted">Enter your account email and we'll send you a reset link.</p>
      <form onSubmit={onSubmit} className="mt-8 space-y-5" noValidate>
        <Input label="Email" type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
        <Button type="submit" size="lg" className="w-full" loading={forgot.isPending}>
          Send reset link
        </Button>
      </form>
      <p className="mt-8 text-center text-sm">
        <Link to="/login" className="font-semibold text-ink-muted hover:text-ink">
          Back to sign in
        </Link>
      </p>
    </div>
  );
}
