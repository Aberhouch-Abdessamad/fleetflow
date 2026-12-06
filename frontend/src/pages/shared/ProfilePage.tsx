import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useAuth, useCurrentUser } from '@/auth/AuthProvider';
import { useUpdatePassword, useUpdateProfile } from '@/api/auth';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardFooter, CardHeader } from '@/components/ui/Card';
import { Input } from '@/components/ui/Form';
import { Avatar } from '@/components/ui/Misc';
import { PageHeader } from '@/components/ui/Page';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors, PASSWORD_HINT, passwordRegex } from '@/lib/forms';
import { ROLE_LABELS } from '@/lib/permissions';

const profileSchema = z.object({
  name: z.string().trim().min(1, 'Enter your name').max(150),
  phone: z.string().trim().max(40),
  job_title: z.string().trim().max(120),
});

const passwordSchema = z
  .object({
    current_password: z.string().min(1, 'Enter your current password'),
    password: z.string().regex(passwordRegex, PASSWORD_HINT),
    password_confirmation: z.string(),
  })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })
  .refine((v) => v.password !== v.current_password, { path: ['password'], message: 'Choose a different password' });

/** "My profile" — shared by every interface. */
export default function ProfilePage({ compact = false }: { compact?: boolean }) {
  const user = useCurrentUser();
  const { refresh } = useAuth();
  const toast = useToast();
  const updateProfile = useUpdateProfile();
  const updatePassword = useUpdatePassword();

  const profile = useForm<z.infer<typeof profileSchema>>({ resolver: zodResolver(profileSchema) });
  const password = useForm<z.infer<typeof passwordSchema>>({ resolver: zodResolver(passwordSchema) });

  useEffect(() => {
    profile.reset({ name: user.name, phone: user.phone ?? '', job_title: user.job_title ?? '' });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user]);

  const onProfile = profile.handleSubmit(async (v) => {
    try {
      await updateProfile.mutateAsync({ name: v.name, phone: v.phone || null, job_title: v.job_title || null });
      await refresh();
      toast.success('Profile updated');
    } catch (e) {
      if (!applyApiErrors(e, profile.setError)) toast.apiError(e);
    }
  });

  const onPassword = password.handleSubmit(async (v) => {
    try {
      const r = await updatePassword.mutateAsync(v);
      password.reset({ current_password: '', password: '', password_confirmation: '' });
      toast.success('Password changed', r.message);
    } catch (e) {
      if (!applyApiErrors(e, password.setError)) toast.apiError(e);
    }
  });

  return (
    <>
      {!compact && <PageHeader title="My profile" description="Your personal details and sign-in security." />}
      <div className={compact ? 'space-y-5' : 'grid gap-6 xl:grid-cols-3'}>
        <Card className="h-fit">
          <CardBody className="flex flex-col items-center gap-3 py-8 text-center">
            <Avatar name={user.name} size="lg" />
            <div>
              <div className="text-lg font-semibold">{user.name}</div>
              <div className="text-sm text-ink-muted">{user.email}</div>
            </div>
            <div className="flex flex-wrap justify-center gap-1">
              {user.roles.map((r) => (
                <Badge key={r} tone="brand">{ROLE_LABELS[r]}</Badge>
              ))}
            </div>
            {user.company && <div className="text-xs text-ink-faint">{user.company.name}{user.branch ? ` · ${user.branch.name}` : ''}</div>}
          </CardBody>
        </Card>

        <div className={compact ? 'space-y-5' : 'space-y-6 xl:col-span-2'}>
          <Card>
            <form onSubmit={onProfile} noValidate>
              <CardHeader title="Personal details" />
              <CardBody className="grid gap-4 sm:grid-cols-2">
                <Input containerClassName="sm:col-span-2" label="Full name" required error={profile.formState.errors.name?.message} {...profile.register('name')} />
                <Input label="Phone" type="tel" error={profile.formState.errors.phone?.message} {...profile.register('phone')} />
                <Input label="Job title" error={profile.formState.errors.job_title?.message} {...profile.register('job_title')} />
                <Input containerClassName="sm:col-span-2" label="Email" value={user.email} disabled hint="Ask an administrator to change your sign-in email." readOnly />
              </CardBody>
              <CardFooter>
                <Button type="submit" disabled={!profile.formState.isDirty} loading={updateProfile.isPending}>Save</Button>
              </CardFooter>
            </form>
          </Card>

          <Card>
            <form onSubmit={onPassword} noValidate>
              <CardHeader title="Change password" description="You'll stay signed in here. Other devices will be signed out." />
              <CardBody className="grid gap-4 sm:grid-cols-2">
                <Input
                  containerClassName="sm:col-span-2"
                  label="Current password"
                  type="password"
                  autoComplete="current-password"
                  error={password.formState.errors.current_password?.message}
                  {...password.register('current_password')}
                />
                <Input label="New password" type="password" autoComplete="new-password" hint={PASSWORD_HINT} error={password.formState.errors.password?.message} {...password.register('password')} />
                <Input label="Confirm new password" type="password" autoComplete="new-password" error={password.formState.errors.password_confirmation?.message} {...password.register('password_confirmation')} />
              </CardBody>
              <CardFooter>
                <Button type="submit" loading={updatePassword.isPending}>Update password</Button>
              </CardFooter>
            </form>
          </Card>
        </div>
      </div>
    </>
  );
}
