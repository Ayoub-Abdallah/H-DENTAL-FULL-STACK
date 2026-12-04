import { cx } from '@/lib/format';

/** Typographic wordmarks for the partner brands strip (no third-party image files needed). */
export function BrandWordmark({ slug, name, className }: { slug: string; name: string; className?: string }) {
  const base = cx('inline-flex select-none items-center whitespace-nowrap text-navy-900', className);
  switch (slug) {
    case '3m':
      return (
        <span dir="ltr" className={cx(base, 'font-display text-[30px] leading-none font-extrabold tracking-[-0.09em]')} style={{ fontStretch: 'condensed', transform: 'scaleX(1.12)' }}>
          3M
        </span>
      );
    case 'kavo':
      return (
        <span dir="ltr" className={cx(base, 'font-display text-[23px] font-bold tracking-[0.02em]')}>
          K<span className="mx-[1px]">Λ</span>VO
        </span>
      );
    case 'dentsply-sirona':
      return (
        <span dir="ltr" className={cx(base, 'gap-1.5')}>
          <svg viewBox="0 0 20 24" className="h-[22px] w-auto" aria-hidden="true">
            <path d="M2 2h9a7 7 0 0 1 0 14H6l-4 0v-5h9a2 2 0 0 0 0-4H2z" fill="currentColor" />
            <path d="M2 18h9v4H2z" fill="currentColor" opacity=".9" />
          </svg>
          <span className="flex flex-col font-sans text-[13px] leading-[1.02] font-medium">
            <span>Dentsply</span>
            <span>Sirona</span>
          </span>
        </span>
      );
    case 'detax':
      return (
        <span dir="ltr" className={cx(base, 'font-display text-[22px] font-extrabold tracking-[-0.01em]')}>
          DETAX
        </span>
      );
    case 'coltene':
      return (
        <span dir="ltr" className={cx(base, 'gap-1.5 font-display text-[15px] font-bold tracking-[0.14em]')}>
          <span className="text-[11px] tracking-[-0.15em] text-primary-500 italic">///</span>
          COLTENE
        </span>
      );
    case 'gc':
      return (
        <span dir="ltr" className={cx(base, 'font-display text-[25px] font-extrabold italic tracking-[0.04em]')}>
          ,&#8217;GC,&#8217;
        </span>
      );
    default:
      return <span className={cx(base, 'font-display text-[19px] font-bold tracking-tight')}>{name}</span>;
  }
}
