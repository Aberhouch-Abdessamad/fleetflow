import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { useForm, type FieldPath } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { AlertCircle, ArrowLeft, ArrowRight, Building2, Check, ClipboardCheck, ImagePlus, MapPin, UserRound, X } from 'lucide-react';
import { useAuth } from '@/auth/AuthProvider';
import { useRegisterCompany } from '@/api/auth';
import { Button } from '@/components/ui/Button';
import { Checkbox, Input, PasswordInput, Select } from '@/components/ui/Form';
import { useToast } from '@/components/ui/Toast';
import { isApiError } from '@/lib/api';
import { applyApiErrors, PASSWORD_HINT, passwordRegex } from '@/lib/forms';
import { cn, countryOptions } from '@/lib/utils';

const phone = z.string().trim().regex(/^[+0-9 ()\-.]{6,40}$/, 'Enter a valid phone number');

const schema = z
  .object({
    name: z.string().trim().min(2, 'Enter the company name').max(150),
    legal_name: z.string().trim().min(2, 'Enter the legal business name').max(200),
    registration_number: z.string().trim().min(1, 'Enter the registration number').max(100),
    email: z.string().trim().email('Enter a valid company email'),
    phone,
    country: z.string().length(2, 'Select a country'),
    city: z.string().trim().min(1, 'Enter the city').max(120),
    address: z.string().trim().min(1, 'Enter the address').max(255),
    contact_person_name: z.string().trim().min(1, 'Enter a contact person').max(150),
    contact_person_phone: z.union([phone, z.literal('')]),
    admin_name: z.string().trim().min(1, 'Enter your full name').max(150),
    admin_email: z.string().trim().email('Enter a valid email'),
    admin_phone: z.string().trim().max(40),
    password: z.string().regex(passwordRegex, PASSWORD_HINT),
    password_confirmation: z.string(),
    accept_terms: z.boolean().refine((v) => v, 'You must accept the terms to continue'),
  })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' });

type FormValues = z.infer<typeof schema>;

const steps: { title: string; description: string; icon: typeof Building2; fields: FieldPath<FormValues>[] }[] = [
  { title: 'Company', description: 'Who you are', icon: Building2, fields: ['name', 'legal_name', 'registration_number', 'email', 'phone'] },
  { title: 'Location', description: 'Where to reach you', icon: MapPin, fields: ['country', 'city', 'address', 'contact_person_name', 'contact_person_phone'] },
  { title: 'Your account', description: 'How you sign in', icon: UserRound, fields: ['admin_name', 'admin_email', 'admin_phone', 'password', 'password_confirmation'] },
  { title: 'Review', description: 'Check and submit', icon: ClipboardCheck, fields: ['accept_terms'] },
];

const PASSWORD_RULES = [
  { label: 'At least 10 characters', test: (v: string) => v.length >= 10 },
  { label: 'An uppercase letter', test: (v: string) => /[A-Z]/.test(v) },
  { label: 'A lowercase letter', test: (v: string) => /[a-z]/.test(v) },
  { label: 'A number', test: (v: string) => /\d/.test(v) },
];

function SectionTitle({ title, description }: { title: string; description: string }) {
  return (
    <div className="mb-5">
      <h2 className="text-base font-semibold text-ink">{title}</h2>
      <p className="mt-0.5 text-sm text-ink-muted">{description}</p>
    </div>
  );
}

function ReviewBlock({ title, onEdit, rows }: { title: string; onEdit: () => void; rows: [string, string | undefined][] }) {
  return (
    <div className="rounded-lg border border-line">
      <div className="flex items-center justify-between border-b border-line px-4 py-2.5">
        <span className="text-sm font-medium text-ink">{title}</span>
        <button type="button" onClick={onEdit} className="text-[13px] font-medium text-brand hover:underline">Edit</button>
      </div>
      <dl className="divide-y divide-line">
        {rows.filter(([, v]) => v).map(([k, v]) => (
          <div key={k} className="grid grid-cols-[140px_1fr] gap-3 px-4 py-2 text-sm">
            <dt className="text-ink-muted">{k}</dt>
            <dd className="break-words text-ink">{v}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}

export default function RegisterCompanyPage() {
  const [step, setStep] = useState(0);
  const [logo, setLogo] = useState<File | null>(null);
  const [logoPreview, setLogoPreview] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const navigate = useNavigate();
  const toast = useToast();
  const { acceptSession } = useAuth();
  const registerCompany = useRegisterCompany();
  const countries = useMemo(countryOptions, []);

  const {
    register,
    handleSubmit,
    trigger,
    setError,
    watch,
    getValues,
    clearErrors,
    formState: { errors },
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    mode: 'onTouched',
    defaultValues: { country: '', contact_person_phone: '', admin_phone: '', accept_terms: false },
  });

  const password = watch('password') ?? '';

  useEffect(() => {
    if (!logo) {
      setLogoPreview(null);
      return;
    }
    const url = URL.createObjectURL(logo);
    setLogoPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [logo]);

  const goTo = (i: number) => {
    setStep(i);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const next = async () => {
    const current = steps[step];
    if (current && (await trigger(current.fields))) {
      const target = Math.min(step + 1, steps.length - 1);
      if (target === steps.length - 1) clearErrors('accept_terms');
      goTo(target);
    }
  };

  const onSubmit = handleSubmit(
    async (values) => {
      setFormError(null);
      const form = new FormData();
      Object.entries(values).forEach(([k, v]) => form.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v));
      if (logo) form.append('logo', logo);

      try {
        const res = await registerCompany.mutateAsync(form);
        acceptSession(res.data.token, res.data.user);
        toast.success('Registration received', 'Our platform team will review your company shortly.');
        navigate('/account-status', { replace: true });
      } catch (e) {
        if (applyApiErrors(e, setError)) {
          const firstWithError = steps.findIndex((s) => s.fields.some((f) => isApiError(e) && f in e.errors));
          if (firstWithError >= 0) goTo(firstWithError);
          if (isApiError(e) && e.errors.logo) setFormError(e.errors.logo[0] ?? null);
        } else {
          setFormError(isApiError(e) ? e.message : 'Registration failed. Check your connection and try again.');
        }
      }
    },
    (errs) => {
      // Client-side errors on earlier steps (e.g. after editing): jump there.
      const first = steps.findIndex((s) => s.fields.some((f) => f in errs));
      if (first >= 0 && first !== step) goTo(first);
    },
  );

  const v = getValues();
  const countryLabel = countries.find((c) => c.value === v.country)?.label;
  const current = steps[step]!;

  return (
    <div>
      <div className="flex items-baseline justify-between gap-4">
        <h1 className="text-2xl font-semibold text-ink">Register your company</h1>
        <span className="shrink-0 text-sm text-ink-faint">Step {step + 1} of {steps.length}</span>
      </div>
      <p className="mt-1.5 text-sm text-ink-muted">Takes about 3 minutes. Our team reviews new companies, usually within one business day.</p>

      {/* Stepper */}
      <ol className="mt-7 grid grid-cols-4 gap-2" aria-label="Registration steps">
        {steps.map((s, i) => {
          const done = i < step;
          const active = i === step;
          return (
            <li key={s.title}>
              <button
                type="button"
                disabled={i > step}
                onClick={() => goTo(i)}
                className="group w-full text-left disabled:cursor-default"
                aria-current={active ? 'step' : undefined}
              >
                <span className={cn('block h-1 rounded-full transition-colors', done || active ? 'bg-brand' : 'bg-line')} />
                <span className="mt-2 flex items-center gap-1.5">
                  {done && <Check className="h-3.5 w-3.5 text-brand" />}
                  <span className={cn('text-xs font-medium', active ? 'text-ink' : done ? 'text-ink-muted group-hover:text-ink' : 'text-ink-faint')}>{s.title}</span>
                </span>
                <span className="hidden text-[11px] text-ink-faint sm:block">{s.description}</span>
              </button>
            </li>
          );
        })}
      </ol>

      <form
        // Enter on an earlier step moves forward instead of submitting the whole form.
        onSubmit={(e) => {
          if (step < steps.length - 1) {
            e.preventDefault();
            void next();
          } else {
            void onSubmit(e);
          }
        }}
        className="mt-8"
        noValidate
      >
        {formError && (
          <div role="alert" className="mb-5 flex items-start gap-2.5 rounded-lg border border-danger/25 bg-danger-soft px-3.5 py-3 text-sm text-danger">
            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
            <span>{formError}</span>
          </div>
        )}

        {/* Step 1 — company */}
        <div className={cn(step !== 0 && 'hidden')}>
          <SectionTitle title="Company details" description="As they appear on your official registration." />
          <div className="grid gap-4 sm:grid-cols-2">
            <Input containerClassName="sm:col-span-2" label="Company name" required placeholder="e.g. Atlas Freight" error={errors.name?.message} {...register('name')} />
            <Input containerClassName="sm:col-span-2" label="Legal business name" required placeholder="e.g. Atlas Freight SARL" error={errors.legal_name?.message} {...register('legal_name')} />
            <Input label="Registration number" required error={errors.registration_number?.message} {...register('registration_number')} />
            <Input label="Company phone" type="tel" required placeholder="+212 5…" error={errors.phone?.message} {...register('phone')} />
            <Input containerClassName="sm:col-span-2" label="Company email" type="email" required placeholder="contact@company.com" error={errors.email?.message} {...register('email')} />

            <div className="sm:col-span-2">
              <span className="text-[13px] font-medium text-ink">Logo <span className="font-normal text-ink-faint">(optional)</span></span>
              <div className="mt-1.5 flex items-center gap-4 rounded-lg border border-dashed border-line-strong p-3">
                <span className="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-surface-sunken">
                  {logoPreview ? <img src={logoPreview} alt="Logo preview" className="h-full w-full object-contain" /> : <ImagePlus className="h-5 w-5 text-ink-faint" />}
                </span>
                <div className="min-w-0 flex-1 text-sm">
                  <div className="truncate text-ink">{logo ? logo.name : 'Upload your logo'}</div>
                  <div className="text-xs text-ink-faint">PNG, JPG or WebP, up to 2 MB</div>
                </div>
                {logo ? (
                  <Button size="icon" variant="ghost" aria-label="Remove logo" onClick={() => setLogo(null)}><X className="h-4 w-4" /></Button>
                ) : (
                  <label className="inline-flex h-8 cursor-pointer items-center rounded-lg border border-line-strong bg-surface px-3 text-[13px] font-medium text-ink hover:bg-surface-sunken">
                    Choose file
                    <input
                      type="file"
                      accept="image/png,image/jpeg,image/webp"
                      className="sr-only"
                      onChange={(e) => {
                        const file = e.target.files?.[0] ?? null;
                        e.target.value = '';
                        if (file && file.size > 2 * 1024 * 1024) {
                          setFormError('The logo must be 2 MB or smaller.');
                          return;
                        }
                        setFormError(null);
                        setLogo(file);
                      }}
                    />
                  </label>
                )}
              </div>
            </div>
          </div>
        </div>

        {/* Step 2 — location */}
        <div className={cn(step !== 1 && 'hidden')}>
          <SectionTitle title="Location & contact" description="Your main address and the person we should contact about your account." />
          <div className="grid gap-4 sm:grid-cols-2">
            <Select label="Country" required placeholder="Select a country" options={countries} error={errors.country?.message} {...register('country')} />
            <Input label="City" required error={errors.city?.message} {...register('city')} />
            <Input containerClassName="sm:col-span-2" label="Address" required placeholder="Street, number, area" error={errors.address?.message} {...register('address')} />
            <Input label="Contact person" required error={errors.contact_person_name?.message} {...register('contact_person_name')} />
            <Input label="Contact phone" type="tel" hint="Optional" error={errors.contact_person_phone?.message} {...register('contact_person_phone')} />
          </div>
        </div>

        {/* Step 3 — admin account */}
        <div className={cn(step !== 2 && 'hidden')}>
          <SectionTitle title="Your administrator account" description="You'll manage the company, its users and settings with this account." />
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Full name" required autoComplete="name" error={errors.admin_name?.message} {...register('admin_name')} />
            <Input label="Phone" type="tel" autoComplete="tel" hint="Optional" error={errors.admin_phone?.message} {...register('admin_phone')} />
            <Input containerClassName="sm:col-span-2" label="Work email" type="email" required autoComplete="email" hint="You'll sign in with this address." error={errors.admin_email?.message} {...register('admin_email')} />
            <PasswordInput label="Password" required autoComplete="new-password" error={errors.password?.message} {...register('password')} />
            <PasswordInput label="Confirm password" required autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
            <ul className="grid grid-cols-2 gap-x-4 gap-y-1.5 sm:col-span-2" aria-label="Password requirements">
              {PASSWORD_RULES.map((r) => {
                const ok = r.test(password);
                return (
                  <li key={r.label} className={cn('flex items-center gap-2 text-xs', ok ? 'text-success' : 'text-ink-faint')}>
                    <span className={cn('flex h-4 w-4 items-center justify-center rounded-full', ok ? 'bg-success-soft' : 'bg-surface-sunken')}>
                      {ok ? <Check className="h-3 w-3" /> : <span className="h-1 w-1 rounded-full bg-current" />}
                    </span>
                    {r.label}
                  </li>
                );
              })}
            </ul>
          </div>
        </div>

        {/* Step 4 — review */}
        <div className={cn(step !== 3 && 'hidden')}>
          <SectionTitle title="Review your details" description="Make sure everything is correct before you submit." />
          {step === 3 && (
            <div className="space-y-3">
              <ReviewBlock title="Company" onEdit={() => goTo(0)} rows={[
                ['Company name', v.name], ['Legal name', v.legal_name], ['Registration no.', v.registration_number],
                ['Email', v.email], ['Phone', v.phone], ['Logo', logo?.name],
              ]} />
              <ReviewBlock title="Location & contact" onEdit={() => goTo(1)} rows={[
                ['Address', [v.address, v.city, countryLabel].filter(Boolean).join(', ')], ['Contact person', v.contact_person_name], ['Contact phone', v.contact_person_phone],
              ]} />
              <ReviewBlock title="Administrator" onEdit={() => goTo(2)} rows={[
                ['Name', v.admin_name], ['Email', v.admin_email], ['Phone', v.admin_phone], ['Password', v.password ? '••••••••••' : undefined],
              ]} />
            </div>
          )}
          <div className="mt-5">
            <Checkbox label="I confirm the information is accurate and accept the FleetFlow terms of service." {...register('accept_terms')} />
            {errors.accept_terms && <p className="mt-1 text-xs font-medium text-danger">{errors.accept_terms.message}</p>}
          </div>
        </div>

        <div className="mt-8 flex items-center justify-between gap-3 border-t border-line pt-5">
          {step > 0 ? (
            <Button variant="ghost" icon={<ArrowLeft className="h-4 w-4" />} onClick={() => goTo(step - 1)}>
              Back
            </Button>
          ) : (
            <span className="text-sm text-ink-muted">
              Already registered? <Link to="/login" className="font-medium text-brand hover:underline">Sign in</Link>
            </span>
          )}
          {step < steps.length - 1 ? (
            <Button key="continue" onClick={() => void next()}>
              Continue to {steps[step + 1]!.title.toLowerCase()} <ArrowRight className="h-4 w-4" />
            </Button>
          ) : (
            <Button key="submit" type="submit" loading={registerCompany.isPending}>
              Submit registration
            </Button>
          )}
        </div>
        <span className="sr-only" aria-live="polite">{current.title}</span>
      </form>
    </div>
  );
}
