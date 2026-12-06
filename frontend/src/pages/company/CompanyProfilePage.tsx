import { useEffect, useMemo, useRef } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { ImagePlus } from 'lucide-react';
import { usePermission } from '@/auth/usePermission';
import { useAuth } from '@/auth/AuthProvider';
import { useCompanyProfile, useLogoUrl, useUpdateCompanyProfile, useUploadLogo } from '@/api/company';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card, CardBody, CardFooter, CardHeader } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/Form';
import { Avatar, DetailRow } from '@/components/ui/Misc';
import { CardSkeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/ui/States';
import { useToast } from '@/components/ui/Toast';
import { applyApiErrors } from '@/lib/forms';
import { countryOptions, formatDate } from '@/lib/utils';

const phone = z.string().trim().regex(/^[+0-9 ()\-.]{6,40}$/, 'Enter a valid phone number');
const schema = z.object({
  name: z.string().trim().min(2, 'Enter the company name').max(150),
  phone,
  country: z.string().length(2, 'Select a country'),
  city: z.string().trim().min(1, 'Enter the city').max(120),
  address: z.string().trim().min(1, 'Enter the address').max(255),
  contact_person_name: z.string().trim().min(1, 'Enter a contact person').max(150),
  contact_person_phone: z.union([phone, z.literal('')]),
});
type FormValues = z.infer<typeof schema>;

export default function CompanyProfilePage() {
  const { data: company, error, isLoading, refetch } = useCompanyProfile();
  const canEdit = usePermission('company.profile.update');
  const update = useUpdateCompanyProfile();
  const upload = useUploadLogo();
  const { refresh } = useAuth();
  const toast = useToast();
  const fileRef = useRef<HTMLInputElement>(null);
  const logo = useLogoUrl(company?.has_logo ? '/company/logo' : null);
  const countries = useMemo(countryOptions, []);

  const { register, handleSubmit, reset, setError, formState: { errors, isDirty } } = useForm<FormValues>({ resolver: zodResolver(schema) });

  useEffect(() => {
    if (company) {
      reset({
        name: company.name,
        phone: company.phone,
        country: company.country,
        city: company.city,
        address: company.address,
        contact_person_name: company.contact_person_name,
        contact_person_phone: company.contact_person_phone ?? '',
      });
    }
  }, [company, reset]);

  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />;
  if (isLoading || !company) return <Card><CardSkeleton lines={8} /></Card>;

  const onSubmit = handleSubmit(async (values) => {
    try {
      await update.mutateAsync({ ...values, contact_person_phone: values.contact_person_phone || null });
      await refresh();
      toast.success('Company profile updated');
    } catch (e) {
      if (!applyApiErrors(e, setError)) toast.apiError(e);
    }
  });

  const onLogo = async (file: File | undefined) => {
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      toast.error('Logo too large', 'Use an image of 2 MB or less.');
      return;
    }
    try {
      await upload.mutateAsync(file);
      await refresh();
      toast.success('Logo updated');
    } catch (e) {
      toast.apiError(e, 'Logo upload failed');
    } finally {
      if (fileRef.current) fileRef.current.value = '';
    }
  };

  return (
    <div className="grid items-start gap-6 xl:grid-cols-3">
      <Card className="xl:col-span-2">
        <form onSubmit={onSubmit} noValidate>
          <CardHeader title="Company profile" description="Shown on documents, notifications and to your team." />
          <CardBody>
            <fieldset disabled={!canEdit} className="grid gap-4 sm:grid-cols-2">
              <Input containerClassName="sm:col-span-2" label="Company name" required error={errors.name?.message} {...register('name')} />
              <Input label="Phone" type="tel" required error={errors.phone?.message} {...register('phone')} />
              <Select label="Country" required options={countries} error={errors.country?.message} {...register('country')} />
              <Input label="City" required error={errors.city?.message} {...register('city')} />
              <Input label="Address" required error={errors.address?.message} {...register('address')} />
              <Input label="Contact person" required error={errors.contact_person_name?.message} {...register('contact_person_name')} />
              <Input label="Contact phone" type="tel" error={errors.contact_person_phone?.message} {...register('contact_person_phone')} />
            </fieldset>
          </CardBody>
          {canEdit && (
            <CardFooter>
              <Button variant="secondary" disabled={!isDirty || update.isPending} onClick={() => reset()}>
                Discard
              </Button>
              <Button type="submit" disabled={!isDirty} loading={update.isPending}>
                Save changes
              </Button>
            </CardFooter>
          )}
        </form>
      </Card>

      <div className="space-y-6">
        <Card>
          <CardHeader title="Logo" />
          <CardBody className="flex items-center gap-4">
            <Avatar name={company.name} src={logo.data} size="lg" className="bg-white object-contain p-1" />
            {canEdit ? (
              <div>
                <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" id="logo-upload" onChange={(e) => void onLogo(e.target.files?.[0])} />
                <Button variant="secondary" size="sm" icon={<ImagePlus className="h-4 w-4" />} loading={upload.isPending} onClick={() => fileRef.current?.click()}>
                  {company.has_logo ? 'Replace logo' : 'Upload logo'}
                </Button>
                <p className="mt-2 text-xs text-ink-faint">PNG, JPG or WebP, up to 2 MB.</p>
              </div>
            ) : (
              <p className="text-sm text-ink-muted">Only administrators can change the logo.</p>
            )}
          </CardBody>
        </Card>

        <Card>
          <CardHeader title="Legal information" description="Contact FleetFlow support to change these details." />
          <CardBody className="py-1">
            <dl className="divide-y divide-line">
              <DetailRow label="Legal name">{company.legal_name}</DetailRow>
              <DetailRow label="Registration">{company.registration_number}</DetailRow>
              <DetailRow label="Email">{company.email}</DetailRow>
              <DetailRow label="Status"><StatusBadge status={company.status} /></DetailRow>
              <DetailRow label="Member since">{formatDate(company.approved_at)}</DetailRow>
            </dl>
          </CardBody>
        </Card>
      </div>
    </div>
  );
}
