import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft, ArrowRight, Building2, KeyRound, Mail, MailCheck, Phone, ShieldCheck, User as UserIcon } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api, ApiError } from '@/lib/api';
import { firstName } from '@/lib/format';
import { useSettings } from '@/lib/settings';
import type { User } from '@/lib/types';
import { useAuth } from '@/store/auth';
import { useToast } from '@/store/toast';
import { Field, PageLoader, Spinner, useTitle } from '@/components/ui';
import { Divider, FormError, FormNotice, IconInput, OtpInput, PasswordInput, PasswordStrength } from '@/components/AuthKit';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function useNext() {
  const [params] = useSearchParams();
  const next = params.get('next');
  return next && next.startsWith('/') && !next.startsWith('//') ? next : null;
}

const home = (u: User, next: string | null) => next ?? (u.role === 'admin' ? '/admin' : '/compte');

function Heading({ icon, title, subtitle, step }: { icon?: ReactNode; title: string; subtitle?: ReactNode; step?: string }) {
  return (
    <div className="mb-8">
      {icon && <span className="mb-6 grid size-14 place-items-center rounded-2xl bg-primary-50 text-primary-600 ring-1 ring-primary-100">{icon}</span>}
      {step && <p className="mb-2 text-xs font-semibold tracking-wider text-primary-600 uppercase">{step}</p>}
      <h1 className="text-[30px] leading-tight font-extrabold tracking-[-0.02em] sm:text-[34px]">{title}</h1>
      {subtitle && <p className="mt-2.5 text-[15px] leading-relaxed text-muted">{subtitle}</p>}
    </div>
  );
}

function SubmitButton({ busy, children, disabled }: { busy: boolean; children: ReactNode; disabled?: boolean }) {
  return (
    <button type="submit" className="btn-primary group w-full" disabled={busy || disabled}>
      {busy && <Spinner className="size-4 text-white" />}
      {children}
      {!busy && <ArrowRight className="size-4 transition group-hover:translate-x-0.5 rtl:rotate-180 rtl:group-hover:-translate-x-0.5" />}
    </button>
  );
}

function errorMessage(err: unknown, t: ReturnType<typeof useI18n>['t']): string {
  if (err instanceof ApiError) {
    if (err.code === 'TOO_MANY_ATTEMPTS') return t('auth.tooMany');
    if (err.code === 'INVALID_CREDENTIALS') return t('auth.invalid');
  }
  return t('common.error');
}

/* ------------------------------------------------------------------ Login */

export function Login() {
  const { t } = useI18n();
  useTitle(t('auth.loginTitle'));
  const { login, user, ready } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const next = useNext();
  const [params] = useSearchParams();
  const [email, setEmail] = useState(params.get('email') ?? '');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  if (!ready) return <PageLoader />;
  if (user && !busy) return <Navigate to={home(user, next)} replace />;

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setError('');
    setBusy(true);
    try {
      const u = await login(email, password);
      if (u.role === 'admin') await import('@/admin/AdminApp').catch(() => undefined);
      toast({ kind: 'success', message: t('auth.welcome', { name: firstName(u.fullName) }) });
      navigate(home(u, next), { replace: true });
    } catch (err) {
      setError(errorMessage(err, t));
    } finally {
      setBusy(false);
    }
  };

  const forgotHref = `/mot-de-passe-oublie${EMAIL_RE.test(email) ? `?email=${encodeURIComponent(email)}` : ''}`;

  return (
    <>
      <Heading title={t('auth.loginTitle')} subtitle={t('auth.loginSubtitle')} />
      <form onSubmit={submit} className="space-y-5">
        <Field label={t('auth.email')}>
          <IconInput
            icon={Mail}
            dir="ltr"
            type="email"
            autoComplete="email"
            placeholder={t('auth.emailPlaceholder')}
            value={email}
            onChange={(e) => {
              setEmail(e.target.value);
              setError('');
            }}
            aria-invalid={!!error}
            autoFocus={!email}
            required
          />
        </Field>
        <div>
          <div className="mb-1.5 flex items-center justify-between gap-3">
            <label htmlFor="login-password" className="font-display text-[13px] font-semibold text-navy-800">
              {t('auth.password')}
            </label>
            <Link to={forgotHref} className="text-[13px] font-semibold text-primary-600 hover:underline">
              {t('auth.forgot')}
            </Link>
          </div>
          <PasswordInput
            id="login-password"
            value={password}
            onChange={(v) => {
              setPassword(v);
              setError('');
            }}
            autoComplete="current-password"
            placeholder={t('auth.passwordPlaceholder')}
            invalid={!!error}
            autoFocus={!!email}
          />
        </div>
        {error && <FormError>{error}</FormError>}
        <SubmitButton busy={busy}>{t('auth.submitLogin')}</SubmitButton>
        <p className="flex items-center justify-center gap-1.5 text-xs text-subtle">
          <ShieldCheck className="size-3.5" /> {t('auth.secure')}
        </p>
      </form>
      <div className="mt-8 space-y-6">
        <Divider label={t('auth.or')} />
        <div className="space-y-3 text-center">
          <p className="text-sm text-muted">{t('auth.newHere')}</p>
          <Link to={`/inscription${next ? `?next=${encodeURIComponent(next)}` : ''}`} className="btn-outline w-full">
            {t('auth.createAccountCta')}
          </Link>
          <p className="pt-1 text-sm text-muted">
            {t('auth.guestTrack')}{' '}
            <Link to="/suivi" className="font-semibold text-primary-600 hover:underline">
              {t('auth.guestTrackLink')}
            </Link>
          </p>
        </div>
      </div>
    </>
  );
}

/* ------------------------------------------------------------------ Register */

export function Register() {
  const { t } = useI18n();
  useTitle(t('auth.registerTitle'));
  const { register, user, ready } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const next = useNext();
  const [form, setForm] = useState({ fullName: '', email: '', password: '', phone: '', company: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  if (!ready) return <PageLoader />;
  if (user && !busy) return <Navigate to={next ?? '/compte'} replace />;

  const set = (k: keyof typeof form) => (v: string) => {
    setForm((f) => ({ ...f, [k]: v }));
    setErrors((e) => ({ ...e, [k]: '', _: '' }));
  };

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    const errs: Record<string, string> = {};
    if (form.fullName.trim().length < 2) errs.fullName = t('checkout.required');
    if (!EMAIL_RE.test(form.email)) errs.email = t('checkout.invalidEmail');
    if (form.password.length < 8) errs.password = t('auth.passwordHint');
    if (form.phone && !/^[+0-9 ()-]{9,20}$/.test(form.phone)) errs.phone = t('checkout.invalidPhone');
    setErrors(errs);
    if (Object.keys(errs).length) return;
    setBusy(true);
    try {
      const u = await register({ ...form, phone: form.phone || undefined, company: form.company || undefined });
      toast({ kind: 'success', message: t('auth.welcome', { name: firstName(u.fullName) }) });
      navigate(next ?? '/compte', { replace: true });
    } catch (err) {
      if (err instanceof ApiError && err.code === 'EMAIL_TAKEN') setErrors({ email: t('auth.emailTaken') });
      else setErrors({ _: t('common.error') });
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <Heading title={t('auth.registerTitle')} subtitle={t('auth.registerSubtitle')} />
      <form onSubmit={submit} noValidate className="grid gap-4 sm:grid-cols-2">
        <Field label={t('auth.fullName')} error={errors.fullName} className="sm:col-span-2">
          <IconInput icon={UserIcon} autoComplete="name" value={form.fullName} onChange={(e) => set('fullName')(e.target.value)} aria-invalid={!!errors.fullName} autoFocus />
        </Field>
        <Field label={t('auth.email')} error={errors.email} className="sm:col-span-2">
          <IconInput icon={Mail} dir="ltr" type="email" autoComplete="email" placeholder={t('auth.emailPlaceholder')} value={form.email} onChange={(e) => set('email')(e.target.value)} aria-invalid={!!errors.email} />
        </Field>
        <Field label={t('auth.phone')} error={errors.phone}>
          <IconInput icon={Phone} dir="ltr" type="tel" autoComplete="tel" placeholder="0555 12 34 56" value={form.phone} onChange={(e) => set('phone')(e.target.value)} aria-invalid={!!errors.phone} />
        </Field>
        <Field label={t('auth.company')}>
          <IconInput icon={Building2} autoComplete="organization" value={form.company} onChange={(e) => set('company')(e.target.value)} />
        </Field>
        <Field label={t('auth.password')} error={errors.password} className="sm:col-span-2">
          <PasswordInput value={form.password} onChange={set('password')} autoComplete="new-password" placeholder={t('auth.newPasswordPlaceholder')} invalid={!!errors.password} />
          {!errors.password && <PasswordStrength value={form.password} />}
        </Field>
        {errors._ && (
          <div className="sm:col-span-2">
            <FormError>{errors._}</FormError>
          </div>
        )}
        <div className="pt-1 sm:col-span-2">
          <SubmitButton busy={busy}>{t('auth.submitRegister')}</SubmitButton>
        </div>
        <p className="text-center text-xs leading-relaxed text-subtle sm:col-span-2">{t('auth.terms')}</p>
      </form>
      <p className="mt-8 border-t border-line pt-6 text-center text-sm text-muted">
        {t('auth.hasAccount')}{' '}
        <Link to={`/connexion${next ? `?next=${encodeURIComponent(next)}` : ''}`} className="font-semibold text-primary-600 hover:underline">
          {t('nav.login')}
        </Link>
      </p>
    </>
  );
}

/* ------------------------------------------------------------------ Forgot password */

type Step = 'email' | 'code' | 'password';
const RESEND_SECONDS = 60;

function maskEmail(email: string): string {
  const [user, domain] = email.split('@');
  if (!domain) return email;
  return `${user.slice(0, 2)}${'•'.repeat(Math.max(1, Math.min(6, user.length - 2)))}@${domain}`;
}

export function ForgotPassword() {
  const { t, lang } = useI18n();
  useTitle(t('auth.forgotTitle'));
  const { user, ready, signIn } = useAuth();
  const { data: settings } = useSettings();
  const toast = useToast();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [step, setStep] = useState<Step>('email');
  const [email, setEmail] = useState(params.get('email') ?? '');
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const [cooldown, setCooldown] = useState(0);

  useEffect(() => {
    if (cooldown <= 0) return;
    const id = setTimeout(() => setCooldown((c) => c - 1), 1000);
    return () => clearTimeout(id);
  }, [cooldown]);

  if (!ready) return <PageLoader />;
  if (user && !busy) return <Navigate to={home(user, null)} replace />;

  const fail = (err: unknown) => {
    if (err instanceof ApiError) {
      if (err.code === 'TOO_MANY_ATTEMPTS') return setError(t('auth.tooMany'));
      if (err.code === 'INVALID_CODE' && typeof err.fields?.remaining === 'number') return setError(t('auth.invalidCode', { n: err.fields.remaining }));
      if (err.code === 'INVALID_CODE' || err.code === 'CODE_EXPIRED') return setError(t('auth.codeExpired'));
      if (err.code === 'EMAIL_UNAVAILABLE') return setError(t('auth.resetUnavailable'));
    }
    setError(t('common.error'));
  };

  const run = async (fn: () => Promise<void>) => {
    setError('');
    setNotice('');
    setBusy(true);
    try {
      await fn();
    } catch (err) {
      fail(err);
    } finally {
      setBusy(false);
    }
  };

  const sendCode = (resend = false) =>
    run(async () => {
      await api('/auth/forgot-password', { method: 'POST', json: { email, locale: lang } });
      setCode('');
      setCooldown(RESEND_SECONDS);
      setStep('code');
      if (resend) setNotice(t('auth.codeSent'));
    });

  const verify = (value = code) =>
    run(async () => {
      await api('/auth/verify-reset-code', { method: 'POST', json: { email, code: value } });
      setStep('password');
    });

  const reset = () =>
    run(async () => {
      const session = await api<{ token: string; user: User }>('/auth/reset-password', { method: 'POST', json: { email, code, password, locale: lang } });
      const u = signIn(session);
      toast({ kind: 'success', message: t('auth.resetDone', { name: firstName(u.fullName) }) });
      navigate(home(u, null), { replace: true });
    });

  if (settings?.password_reset === '0') {
    return (
      <>
        <Heading icon={<KeyRound className="size-6" />} title={t('auth.forgotTitle')} subtitle={t('auth.resetUnavailable')} />
        <Link to="/contact" className="btn-primary w-full">
          {t('auth.contactUs')}
        </Link>
        <BackToLogin email={email} />
      </>
    );
  }

  if (step === 'email') {
    return (
      <>
        <Heading icon={<KeyRound className="size-6" />} step={t('auth.step', { n: 1 })} title={t('auth.forgotTitle')} subtitle={t('auth.forgotSubtitle')} />
        <form
          className="space-y-5"
          onSubmit={(e) => {
            e.preventDefault();
            if (!EMAIL_RE.test(email)) return setError(t('checkout.invalidEmail'));
            void sendCode();
          }}
          noValidate
        >
          <Field label={t('auth.email')}>
            <IconInput
              icon={Mail}
              dir="ltr"
              type="email"
              autoComplete="email"
              placeholder={t('auth.emailPlaceholder')}
              value={email}
              onChange={(e) => {
                setEmail(e.target.value);
                setError('');
              }}
              aria-invalid={!!error}
              autoFocus
            />
          </Field>
          {error && <FormError>{error}</FormError>}
          <SubmitButton busy={busy}>{t('auth.sendCode')}</SubmitButton>
        </form>
        <BackToLogin email={email} />
      </>
    );
  }

  if (step === 'code') {
    return (
      <>
        <Heading
          icon={<MailCheck className="size-6" />}
          step={t('auth.step', { n: 2 })}
          title={t('auth.codeTitle')}
          subtitle={t('auth.codeSubtitle', { email: maskEmail(email) })}
        />
        <form
          className="space-y-5"
          onSubmit={(e) => {
            e.preventDefault();
            if (/^\d{6}$/.test(code)) void verify();
          }}
        >
          <OtpInput
            value={code}
            disabled={busy}
            invalid={!!error}
            onChange={(v) => {
              setCode(v);
              setError('');
              // Submit as soon as the sixth digit is in.
              if (/^\d{6}$/.test(v)) void verify(v);
            }}
          />
          {error && <FormError>{error}</FormError>}
          {notice && !error && <FormNotice>{notice}</FormNotice>}
          <SubmitButton busy={busy} disabled={!/^\d{6}$/.test(code)}>
            {t('auth.verify')}
          </SubmitButton>
          <p className="text-center text-[13px] leading-relaxed text-muted">{t('auth.checkSpam')}</p>
          <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm">
            <button type="button" onClick={() => void sendCode(true)} disabled={cooldown > 0 || busy} className="font-semibold text-primary-600 hover:underline disabled:cursor-default disabled:text-subtle disabled:no-underline">
              {cooldown > 0 ? t('auth.resendIn', { s: cooldown }) : t('auth.resend')}
            </button>
            <button
              type="button"
              onClick={() => {
                setStep('email');
                setError('');
                setNotice('');
              }}
              className="font-semibold text-muted hover:text-navy-800"
            >
              {t('auth.changeEmail')}
            </button>
          </div>
        </form>
      </>
    );
  }

  return (
    <>
      <Heading icon={<ShieldCheck className="size-6" />} step={t('auth.step', { n: 3 })} title={t('auth.newPasswordTitle')} subtitle={t('auth.newPasswordSubtitle')} />
      <form
        className="space-y-5"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          if (password.length < 8) return setError(t('auth.passwordHint'));
          if (password !== confirm) return setError(t('auth.passwordsMismatch'));
          void reset();
        }}
      >
        {/* Lets password managers save the new password under the right account. */}
        <input type="email" autoComplete="username" value={email} readOnly hidden />
        <Field label={t('auth.newPassword')}>
          <PasswordInput value={password} onChange={(v) => (setPassword(v), setError(''))} autoComplete="new-password" placeholder={t('auth.newPasswordPlaceholder')} autoFocus />
          <PasswordStrength value={password} />
        </Field>
        <Field label={t('auth.confirmPassword')}>
          <PasswordInput value={confirm} onChange={(v) => (setConfirm(v), setError(''))} autoComplete="new-password" invalid={!!confirm && confirm !== password} />
        </Field>
        {error && <FormError>{error}</FormError>}
        <SubmitButton busy={busy}>{t('auth.savePassword')}</SubmitButton>
        <p className="text-center text-xs leading-relaxed text-subtle">{t('auth.otherSessions')}</p>
      </form>
    </>
  );
}

function BackToLogin({ email }: { email: string }) {
  const { t } = useI18n();
  return (
    <p className="mt-8 border-t border-line pt-6 text-center text-sm">
      <Link to={`/connexion${EMAIL_RE.test(email) ? `?email=${encodeURIComponent(email)}` : ''}`} className="inline-flex items-center gap-2 font-semibold text-primary-600 hover:underline">
        <ArrowLeft className="size-4 rtl:rotate-180" /> {t('auth.backToLogin')}
      </Link>
    </p>
  );
}
