import { useRef, useState, type ClipboardEvent, type InputHTMLAttributes, type KeyboardEvent, type ReactNode } from 'react';
import { AlertCircle, CheckCircle2, Eye, EyeOff, Lock, type LucideIcon } from 'lucide-react';
import { useI18n } from '@/i18n';
import { cx } from '@/lib/format';

/** Text input with a leading icon. */
export function IconInput({ icon: Icon, className = '', ...props }: { icon: LucideIcon } & InputHTMLAttributes<HTMLInputElement>) {
  return (
    <div className="group relative" dir={props.dir}>
      <Icon className="pointer-events-none absolute start-4 top-1/2 size-[18px] -translate-y-1/2 text-subtle transition group-focus-within:text-primary-500" />
      <input className={cx('input ps-11', className)} {...props} />
    </div>
  );
}

export function PasswordInput({
  id,
  value,
  onChange,
  autoComplete,
  invalid,
  placeholder,
  autoFocus,
}: {
  id?: string;
  value: string;
  onChange: (v: string) => void;
  autoComplete: string;
  invalid?: boolean;
  placeholder?: string;
  autoFocus?: boolean;
}) {
  const { t } = useI18n();
  const [show, setShow] = useState(false);
  const [caps, setCaps] = useState(false);
  const onKey = (e: KeyboardEvent<HTMLInputElement>) => setCaps(e.getModifierState?.('CapsLock') ?? false);
  return (
    <>
      <div className="group relative" dir="ltr">
        <Lock className="pointer-events-none absolute start-4 top-1/2 size-[18px] -translate-y-1/2 text-subtle transition group-focus-within:text-primary-500" />
        <input
          id={id}
          className="input ps-11 pe-12"
          type={show ? 'text' : 'password'}
          autoComplete={autoComplete}
          placeholder={placeholder}
          value={value}
          onChange={(e) => onChange(e.target.value)}
          onKeyUp={onKey}
          onKeyDown={onKey}
          onBlur={() => setCaps(false)}
          aria-invalid={invalid}
          autoFocus={autoFocus}
          required
        />
        <button
          type="button"
          onClick={() => setShow((s) => !s)}
          className="absolute end-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-lg text-muted transition hover:bg-primary-50 hover:text-navy-800"
          aria-label={show ? t('auth.hidePassword') : t('auth.showPassword')}
          aria-pressed={show}
        >
          {show ? <EyeOff className="size-[18px]" /> : <Eye className="size-[18px]" />}
        </button>
      </div>
      {caps && (
        <span className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-amber-600">
          <AlertCircle className="size-3.5" /> {t('auth.capsLock')}
        </span>
      )}
    </>
  );
}

/** 0-4: length, mixed case, digits, symbols. Not a security control, only guidance for the person typing. */
export function passwordScore(pw: string): number {
  if (!pw) return 0;
  let s = 0;
  if (pw.length >= 8) s++;
  if (pw.length >= 12) s++;
  if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) s++;
  if (/\d/.test(pw) && /[^A-Za-z0-9]/.test(pw)) s++;
  else if (/\d/.test(pw) || /[^A-Za-z0-9]/.test(pw)) s += 0.5;
  return pw.length < 8 ? Math.min(s, 1) : Math.min(4, Math.round(s));
}

export function PasswordStrength({ value }: { value: string }) {
  const { t } = useI18n();
  if (!value) return null;
  const score = passwordScore(value);
  const labels = [t('auth.strength0'), t('auth.strength1'), t('auth.strength2'), t('auth.strength3'), t('auth.strength4')];
  const colors = ['bg-red-400', 'bg-red-400', 'bg-amber-400', 'bg-emerald-400', 'bg-emerald-500'];
  return (
    <div className="mt-2" aria-live="polite">
      <div className="flex gap-1.5">
        {[1, 2, 3, 4].map((i) => (
          <span key={i} className={cx('h-1.5 flex-1 rounded-full transition-colors', i <= Math.max(score, 1) ? colors[score] : 'bg-line')} />
        ))}
      </div>
      <p className={cx('mt-1.5 text-xs font-medium', score >= 3 ? 'text-emerald-600' : score === 2 ? 'text-amber-600' : 'text-red-500')}>{labels[score]}</p>
    </div>
  );
}

export function FormError({ children }: { children: ReactNode }) {
  return (
    <p role="alert" className="flex items-start gap-2.5 rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-sm font-medium text-red-600">
      <AlertCircle className="mt-0.5 size-4 shrink-0" /> <span>{children}</span>
    </p>
  );
}

export function FormNotice({ children }: { children: ReactNode }) {
  return (
    <p role="status" className="flex items-start gap-2.5 rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
      <CheckCircle2 className="mt-0.5 size-4 shrink-0" /> <span>{children}</span>
    </p>
  );
}

export function Divider({ label }: { label: string }) {
  return (
    <div className="flex items-center gap-4 text-xs font-medium tracking-wider text-subtle uppercase">
      <span className="h-px flex-1 bg-line" />
      {label}
      <span className="h-px flex-1 bg-line" />
    </div>
  );
}

/** Six single-digit boxes. Typing advances, Backspace goes back, pasting "123456" fills them all. */
export function OtpInput({ value, onChange, invalid, disabled }: { value: string; onChange: (v: string) => void; invalid?: boolean; disabled?: boolean }) {
  const { t } = useI18n();
  const refs = useRef<(HTMLInputElement | null)[]>([]);
  // Empty boxes are kept as spaces so clearing a middle box does not shift the digits after it.
  const digits = Array.from({ length: 6 }, (_, i) => (value[i] ?? '').trim());
  const focus = (i: number) => refs.current[Math.max(0, Math.min(5, i))]?.focus();

  const setAt = (i: number, d: string) => {
    const next = digits.slice();
    next[i] = d;
    onChange(next.map((x) => x || ' ').join('').trimEnd());
  };
  const onPaste = (e: ClipboardEvent<HTMLInputElement>) => {
    const pasted = e.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6);
    if (!pasted) return;
    e.preventDefault();
    onChange(pasted);
    focus(pasted.length);
  };
  return (
    <div dir="ltr" className="flex justify-between gap-2 sm:gap-3" role="group" aria-label={t('auth.codeLabel')}>
      {digits.map((d, i) => (
        <input
          key={i}
          ref={(el) => {
            refs.current[i] = el;
          }}
          value={d}
          disabled={disabled}
          inputMode="numeric"
          autoComplete={i === 0 ? 'one-time-code' : 'off'}
          maxLength={1}
          aria-label={`${t('auth.codeLabel')} ${i + 1}`}
          aria-invalid={invalid}
          autoFocus={i === 0}
          onPaste={onPaste}
          onFocus={(e) => e.target.select()}
          onChange={(e) => {
            const v = e.target.value.replace(/\D/g, '');
            if (v.length > 1) {
              // Some phones put the whole SMS/e-mail code into the first box.
              onChange(v.slice(0, 6));
              focus(v.length);
              return;
            }
            setAt(i, v);
            if (v) focus(i + 1);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Backspace' && !digits[i] && i > 0) {
              e.preventDefault();
              setAt(i - 1, '');
              focus(i - 1);
            } else if (e.key === 'ArrowLeft') focus(i - 1);
            else if (e.key === 'ArrowRight') focus(i + 1);
          }}
          className={cx(
            'h-14 w-full min-w-0 rounded-xl border bg-white text-center font-display text-[24px] font-bold text-navy-900 transition outline-none sm:h-16 sm:text-[28px]',
            'focus:border-primary-400 focus:shadow-[0_0_0_4px_rgba(15,150,199,0.12)]',
            invalid ? 'border-red-400' : d ? 'border-primary-300 bg-primary-50/40' : 'border-line-strong',
          )}
        />
      ))}
    </div>
  );
}
