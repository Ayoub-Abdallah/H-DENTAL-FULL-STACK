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
