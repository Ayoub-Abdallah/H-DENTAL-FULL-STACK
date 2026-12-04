import { Link } from 'react-router-dom';
import { useI18n } from '@/i18n';
import type { Category } from '@/lib/types';
import { Arrow } from './ui';

export function CategoryCard({ category }: { category: Category }) {
  const { pick } = useI18n();
  return (
    <Link
      to={`/categories/${category.slug}`}
      className="group card flex h-full flex-col overflow-hidden p-1.5 transition-all duration-300 hover:-translate-y-1 hover:shadow-[var(--shadow-card-hover)]"
    >
      <div className="flex aspect-[4/3] items-center justify-center overflow-hidden rounded-[14px] bg-gradient-to-b from-[#f4f7fc] to-[#eef3fa]">
        {category.image && (
          <img
            src={category.image}
            alt={pick(category.name)}
            loading="lazy"
            className="h-full w-full object-contain mix-blend-multiply transition-transform duration-500 group-hover:scale-[1.06]"
          />
        )}
      </div>
      <div className="flex min-h-[58px] flex-1 items-center justify-between gap-2 px-3 py-2.5">
        <span className="font-display text-[13px] leading-[1.3] font-semibold text-navy-900">{pick(category.name)}</span>
        <Arrow className="size-[15px] text-primary-500 transition-transform duration-300 group-hover:translate-x-1 rtl:group-hover:-translate-x-1" />
      </div>
    </Link>
  );
}
