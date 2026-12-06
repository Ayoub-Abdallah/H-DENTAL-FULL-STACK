import { Link } from 'react-router-dom';
import { cx } from '@/lib/format';

/** Official H Dental Products mark (logo-Photoroom.png), used in the header, auth panel and e-mails. */
export function LogoMark({ className }: { className?: string }) {
  return (
    <img
      src="/images/h-dental-logo.png"
      alt=""
      aria-hidden="true"
      className={cx('object-contain', className)}
    />
  );
}

/** Shown instead of a product photo when the product has none yet (e.g. just published from the POS). */
export function ProductPlaceholder({ className }: { className?: string }) {
  return (
    <span aria-hidden="true" className={cx('grid size-full place-items-center rounded-2xl bg-[radial-gradient(circle_at_50%_40%,#eef5ff,transparent_70%)]', className)}>
      <img src="/images/h-dental-logo.png" alt="" className="w-[38%] max-w-[72px] object-contain opacity-25 grayscale" />
    </span>
  );
}

export function Logo({ className, light = false, to = '/' }: { className?: string; light?: boolean; to?: string }) {
  return (
    <Link to={to} className={cx('group flex items-center gap-3', className)} aria-label="H Dental Products">
      <LogoMark className="h-[46px] w-[46px] shrink-0 transition-transform duration-300 group-hover:-rotate-6" />
      <span
        dir="ltr"
        className={cx(
          'flex flex-col font-display text-[15px] leading-[1.18] font-extrabold tracking-[0.16em]',
          light ? 'text-white' : 'text-navy-900',
        )}
      >
        <span>H DENTAL</span>
        <span className={light ? 'text-[#8fe6ff]' : 'text-primary-600'}>PRODUCTS</span>
      </span>
    </Link>
  );
}
