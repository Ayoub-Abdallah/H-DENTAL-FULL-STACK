import { Link } from 'react-router-dom';
import { ArrowRight, ChevronLeft, ChevronRight, Loader2, Minus, Plus, Star } from 'lucide-react';
import { useEffect, type ReactNode } from 'react';
import { useI18n } from '@/i18n';
import { cx, formatDA } from '@/lib/format';
import { useShowPrices } from '@/lib/settings';

export function useTitle(title?: string) {
  const { t } = useI18n();
  useEffect(() => {
    document.title = title ? `${title} | H Dental Products` : t('meta.title');
  }, [title, t]);
}

export function Arrow({ className }: { className?: string }) {
  return <ArrowRight className={cx('size-4 shrink-0 rtl:rotate-180', className)} strokeWidth={2.2} />;
}

export function Spinner({ className }: { className?: string }) {
  return <Loader2 className={cx('size-5 animate-spin text-primary-500', className)} />;
}

export function PageLoader() {
  return (
    <div className="flex min-h-[40vh] items-center justify-center">
      <Spinner className="size-8" />
    </div>
  );
}

export function Stars({ value, size = 'sm' }: { value: number; size?: 'sm' | 'md' | 'lg' }) {
  const px = size === 'lg' ? 'size-5' : size === 'md' ? 'size-4' : 'size-[11px]';
  return (
    <span className="inline-flex items-center gap-[1px]" aria-label={`${value}/5`}>
      {[1, 2, 3, 4, 5].map((i) => {
        const fill = Math.max(0, Math.min(1, value - (i - 1)));
        return (
          <span key={i} className={cx('relative inline-block', px)}>
            <Star className={cx('absolute inset-0 text-[#ffd59a]', px)} fill="currentColor" strokeWidth={0} />
            <span className="absolute inset-0 overflow-hidden" style={{ width: `${fill * 100}%` }}>
              <Star className={cx('text-star', px)} fill="currentColor" strokeWidth={0} />
            </span>
          </span>
        );
      })}
    </span>
  );
}

/** An amount in DA, or "Prix sur demande" when the shop hides its prices. */
export function Price({ amount, className }: { amount: number | null | undefined; className?: string }) {
  const { lang, t } = useI18n();
  const showPrices = useShowPrices();
  if (!showPrices || amount === null || amount === undefined) {
    return <span className={cx('whitespace-nowrap', className, '!text-[0.8em] !font-semibold')}>{t('price.onRequest')}</span>;
  }
  return (
    <span dir="ltr" className={cx('whitespace-nowrap', className)}>
      {formatDA(amount, lang)}
    </span>
  );
}

export function SectionHeading({
  pill,
  title,
  subtitle,
  link,
}: {
  pill?: string;
  title: string;
  subtitle?: string;
  link?: { to: string; label: string };
}) {
  return (
    <div className="flex flex-wrap items-end justify-between gap-4">
      <div>
        {pill && <span className="pill mb-2.5">{pill}</span>}
        <h2 className="text-[28px] leading-tight font-extrabold tracking-[-0.02em] sm:text-[32px]">{title}</h2>
        {subtitle && <p className="mt-1.5 text-[15px] text-muted">{subtitle}</p>}
      </div>
      {link && (
        <Link to={link.to} className="link-arrow mb-2">
          {link.label}
          <Arrow />
        </Link>
      )}
    </div>
  );
}

export function Field({
  label,
  error,
  hint,
  children,
  className,
}: {
  label: string;
  error?: string;
  hint?: string;
  children: ReactNode;
  className?: string;
}) {
  return (
    <label className={cx('block', className)}>
      <span className="label">{label}</span>
      {children}
      {error ? <span className="mt-1.5 block text-xs font-medium text-red-500">{error}</span> : hint ? <span className="mt-1.5 block text-xs text-muted">{hint}</span> : null}
    </label>
  );
}

export function QuantityInput({
  value,
  onChange,
  max,
  size = 'md',
}: {
  value: number;
  onChange: (v: number) => void;
  max?: number;
  size?: 'sm' | 'md';
}) {
  const h = size === 'sm' ? 'h-9' : 'h-12';
  const w = size === 'sm' ? 'w-9' : 'w-11';
  return (
    <div className={cx('inline-flex items-center rounded-xl border border-line-strong bg-white', h)} dir="ltr">
      <button type="button" onClick={() => onChange(Math.max(1, value - 1))} disabled={value <= 1} className={cx('flex h-full items-center justify-center text-navy-800 disabled:opacity-30', w)} aria-label="-">
        <Minus className="size-4" />
      </button>
      <input
        type="number"
        min={1}
        max={max}
        value={value}
        onChange={(e) => {
          const n = Number.parseInt(e.target.value, 10);
          if (Number.isFinite(n)) onChange(Math.max(1, max ? Math.min(n, max) : n));
        }}
        className="h-full w-12 bg-transparent text-center font-display text-[15px] font-semibold text-navy-900 outline-none [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none"
      />
      <button type="button" onClick={() => onChange(max ? Math.min(max, value + 1) : value + 1)} disabled={!!max && value >= max} className={cx('flex h-full items-center justify-center text-navy-800 disabled:opacity-30', w)} aria-label="+">
        <Plus className="size-4" />
      </button>
    </div>
  );
}

export function Breadcrumbs({ items }: { items: { label: string; to?: string }[] }) {
  return (
    <nav className="mb-6 flex flex-wrap items-center gap-1.5 text-[13px] text-muted" aria-label="Breadcrumb">
      {items.map((it, i) => (
        <span key={i} className="flex items-center gap-1.5">
          {i > 0 && <ChevronRight className="size-3.5 text-subtle rtl:rotate-180" />}
          {it.to ? (
            <Link to={it.to} className="transition hover:text-primary-600">
              {it.label}
            </Link>
          ) : (
            <span className="font-medium text-navy-800">{it.label}</span>
          )}
        </span>
      ))}
    </nav>
  );
}

export function Pagination({ page, pages, onChange }: { page: number; pages: number; onChange: (p: number) => void }) {
  const { t } = useI18n();
  if (pages <= 1) return null;
  const nums: (number | '…')[] = [];
  for (let i = 1; i <= pages; i++) {
    if (i === 1 || i === pages || Math.abs(i - page) <= 1) nums.push(i);
    else if (nums[nums.length - 1] !== '…') nums.push('…');
  }
  const btn = 'flex size-10 items-center justify-center rounded-xl font-display text-sm font-semibold transition';
  return (
    <div className="mt-10 flex items-center justify-center gap-1.5">
      <button className={cx(btn, 'text-navy-800 hover:bg-primary-50 disabled:opacity-30')} disabled={page <= 1} onClick={() => onChange(page - 1)} aria-label={t('catalog.prev')}>
        <ChevronLeft className="size-4 rtl:rotate-180" />
      </button>
      {nums.map((n, i) =>
        n === '…' ? (
          <span key={`e${i}`} className="px-1 text-muted">
            …
          </span>
        ) : (
          <button key={n} onClick={() => onChange(n)} className={cx(btn, n === page ? 'bg-primary-600 text-white shadow-[var(--shadow-soft)]' : 'text-navy-800 hover:bg-primary-50')}>
            {n}
          </button>
        ),
      )}
      <button className={cx(btn, 'text-navy-800 hover:bg-primary-50 disabled:opacity-30')} disabled={page >= pages} onClick={() => onChange(page + 1)} aria-label={t('catalog.next')}>
        <ChevronRight className="size-4 rtl:rotate-180" />
      </button>
    </div>
  );
}

export function EmptyState({ icon, title, text, action }: { icon: ReactNode; title: string; text?: string; action?: ReactNode }) {
  return (
    <div className="card flex flex-col items-center px-6 py-16 text-center">
      <div className="mb-5 flex size-16 items-center justify-center rounded-full bg-primary-50 text-primary-500">{icon}</div>
      <h3 className="text-xl font-bold">{title}</h3>
      {text && <p className="mt-2 max-w-md text-[15px] text-muted">{text}</p>}
      {action && <div className="mt-6">{action}</div>}
    </div>
  );
}

export function ErrorState({ onRetry }: { onRetry?: () => void }) {
  const { t } = useI18n();
  return (
    <div className="card px-6 py-12 text-center">
      <p className="text-navy-800">{t('common.error')}</p>
      {onRetry && (
        <button onClick={onRetry} className="btn-outline mt-5 !h-11">
          {t('common.retry')}
        </button>
      )}
    </div>
  );
}

export function PageHeader({ title, subtitle, children }: { title: string; subtitle?: string; children?: ReactNode }) {
  return (
    <div className="mb-8">
      {children}
      <h1 className="text-[32px] leading-tight font-extrabold tracking-[-0.02em] sm:text-[40px]">{title}</h1>
      {subtitle && <p className="mt-2 max-w-2xl text-[15px] text-muted">{subtitle}</p>}
    </div>
  );
}
