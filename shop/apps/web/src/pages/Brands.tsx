import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useI18n } from '@/i18n';
import { api } from '@/lib/api';
import type { Brand } from '@/lib/types';
import { BrandWordmark } from '@/components/BrandWordmark';
import { Arrow, Breadcrumbs, ErrorState, PageHeader, PageLoader, useTitle } from '@/components/ui';

export default function Brands() {
  const { t } = useI18n();
  useTitle(t('catalog.brandsTitle'));
  const { data, isLoading, isError, refetch } = useQuery({ queryKey: ['brands'], queryFn: () => api<Brand[]>('/brands') });
  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('nav.brands') }]} />
      <PageHeader title={t('catalog.brandsTitle')} subtitle={t('catalog.brandsSubtitle')} />
      {isLoading ? (
        <PageLoader />
      ) : isError ? (
        <ErrorState onRetry={refetch} />
      ) : (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {data!.map((b) => (
            <Link key={b.id} to={`/produits?brand=${b.slug}`} className="group card flex flex-col items-center p-6 text-center transition-all duration-300 hover:-translate-y-1 hover:shadow-[var(--shadow-card-hover)]">
              <div className="flex h-20 items-center justify-center">
                {b.logo ? <img src={b.logo} alt={b.name} className="max-h-14 max-w-[160px] object-contain" /> : <BrandWordmark slug={b.slug} name={b.name} className="scale-110" />}
              </div>
              <p className="mt-3 font-display font-bold text-navy-900">{b.name}</p>
              {b.country && <p className="text-xs text-muted">{b.country}</p>}
              <span className="link-arrow mt-4">
                {t('catalog.productsCount', { n: b.productCount ?? 0 })}
                <Arrow />
              </span>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
