import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useI18n } from '@/i18n';
import { api } from '@/lib/api';
import type { Category } from '@/lib/types';
import { Arrow, Breadcrumbs, ErrorState, PageHeader, PageLoader, useTitle } from '@/components/ui';

export default function Categories() {
  const { t, pick } = useI18n();
  useTitle(t('catalog.categoriesTitle'));
  const { data, isLoading, isError, refetch } = useQuery({ queryKey: ['categories'], queryFn: () => api<Category[]>('/categories') });
  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('nav.categories') }]} />
      <PageHeader title={t('catalog.categoriesTitle')} subtitle={t('catalog.categoriesSubtitle')} />
      {isLoading ? (
        <PageLoader />
      ) : isError ? (
        <ErrorState onRetry={refetch} />
      ) : (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {data!.map((c) => (
            <Link key={c.id} to={`/categories/${c.slug}`} className="group card flex items-center gap-5 p-4 transition-all duration-300 hover:-translate-y-1 hover:shadow-[var(--shadow-card-hover)]">
              <div className="flex size-[120px] shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-b from-[#f4f7fc] to-[#eef3fa]">
                {c.image && <img src={c.image} alt="" className="h-full w-full object-contain mix-blend-multiply transition duration-500 group-hover:scale-110" />}
              </div>
              <div className="min-w-0 flex-1">
                <h2 className="text-[18px] font-bold">{pick(c.name)}</h2>
                <p className="mt-1 line-clamp-2 text-[13.5px] text-muted">{pick(c.description)}</p>
                <span className="link-arrow mt-3">
                  {t('catalog.productsCount', { n: c.productCount ?? 0 })}
                  <Arrow />
                </span>
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
