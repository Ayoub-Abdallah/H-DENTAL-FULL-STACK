import { useEffect, useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { SearchX, SlidersHorizontal, X } from 'lucide-react';
import { useI18n, type TKey } from '@/i18n';
import { api, qs } from '@/lib/api';
import { cx } from '@/lib/format';
import type { Brand, Category, ProductList } from '@/lib/types';
import { ProductCard, ProductCardSkeleton } from '@/components/ProductCard';
import { useShowPrices } from '@/lib/settings';
import { Breadcrumbs, EmptyState, ErrorState, Pagination, useTitle } from '@/components/ui';

const SORTS: { value: string; key: TKey }[] = [
  { value: 'popular', key: 'catalog.sortPopular' },
  { value: 'newest', key: 'catalog.sortNewest' },
  { value: 'price_asc', key: 'catalog.sortPriceAsc' },
  { value: 'price_desc', key: 'catalog.sortPriceDesc' },
  { value: 'rating', key: 'catalog.sortRating' },
  { value: 'name', key: 'catalog.sortName' },
];

export default function Products() {
  const { t, pick } = useI18n();
  const { slug: categorySlug } = useParams();
  const [params, setParams] = useSearchParams();
  const [filtersOpen, setFiltersOpen] = useState(false);

  const q = params.get('q') ?? '';
  const category = categorySlug ?? params.get('category') ?? '';
  const brand = params.get('brand') ?? '';
  const min = params.get('min') ?? '';
  const max = params.get('max') ?? '';
  const showPrices = useShowPrices();
  const sort = params.get('sort') ?? 'popular';
  const inStock = params.get('inStock') === '1';
  const page = Number(params.get('page') ?? '1') || 1;

  const [priceDraft, setPriceDraft] = useState({ min, max });
  useEffect(() => setPriceDraft({ min, max }), [min, max]);

  const categories = useQuery({ queryKey: ['categories'], queryFn: () => api<Category[]>('/categories') });
  const brands = useQuery({ queryKey: ['brands'], queryFn: () => api<Brand[]>('/brands') });
  const list = useQuery({
    queryKey: ['products', { q, category, brand, min, max, sort, inStock, page }],
    queryFn: () => api<ProductList>(`/products${qs({ q, category, brand, min, max, sort, inStock: inStock ? 1 : '', page, limit: 12 })}`),
    placeholderData: keepPreviousData,
  });

  const currentCategory = categories.data?.find((c) => c.slug === category);
  const title = q ? t('catalog.searchResults', { q }) : currentCategory ? pick(currentCategory.name) : t('catalog.title');
  useTitle(title);

  const update = (patch: Record<string, string | null>, keepPage = false) => {
    const next = new URLSearchParams(params);
    for (const [k, v] of Object.entries(patch)) {
      if (v === null || v === '') next.delete(k);
      else next.set(k, v);
    }
    if (!keepPage) next.delete('page');
    setParams(next);
  };

  const selectedBrands = brand ? brand.split(',') : [];
  const toggleBrand = (slug: string) => {
    const set = new Set(selectedBrands);
    if (set.has(slug)) set.delete(slug);
    else set.add(slug);
    update({ brand: [...set].join(',') });
  };

  const categoryHref = (slug?: string) => {
    const rest = new URLSearchParams(params);
    rest.delete('category');
    rest.delete('page');
    const s = rest.toString();
    return `${slug ? `/categories/${slug}` : '/produits'}${s ? `?${s}` : ''}`;
  };

  const total = list.data?.total ?? 0;
  const activeFilters = [
    ...selectedBrands.map((b) => ({ label: brands.data?.find((x) => x.slug === b)?.name ?? b, clear: () => toggleBrand(b) })),
    ...(min || max ? [{ label: `${min || 0} – ${max || '∞'} DA`, clear: () => update({ min: null, max: null }) }] : []),
    ...(inStock ? [{ label: t('catalog.inStockOnly'), clear: () => update({ inStock: null }) }] : []),
    ...(q ? [{ label: `« ${q} »`, clear: () => update({ q: null }) }] : []),
  ];

  const filters = (
    <div className="space-y-7">
      <div>
        <h3 className="mb-3 font-display text-[13px] font-bold tracking-wide text-navy-900 uppercase">{t('nav.categories')}</h3>
        <ul className="space-y-0.5">
          <li>
            <Link to={categoryHref()} className={cx('flex items-center justify-between rounded-lg px-3 py-2 text-[14px] transition', !category ? 'bg-primary-50 font-semibold text-primary-600' : 'text-navy-800 hover:bg-sky-soft')}>
              {t('catalog.allCategories')}
            </Link>
          </li>
          {categories.data?.map((c) => (
            <li key={c.id}>
              <Link to={categoryHref(c.slug)} className={cx('flex items-center justify-between rounded-lg px-3 py-2 text-[14px] transition', category === c.slug ? 'bg-primary-50 font-semibold text-primary-600' : 'text-navy-800 hover:bg-sky-soft')}>
                <span>{pick(c.name)}</span>
                <span className="text-xs text-subtle">{c.productCount}</span>
              </Link>
            </li>
          ))}
        </ul>
      </div>

      <div>
        <h3 className="mb-3 font-display text-[13px] font-bold tracking-wide text-navy-900 uppercase">{t('catalog.brands')}</h3>
        <ul className="max-h-64 space-y-1 overflow-y-auto pe-1">
          {brands.data
            ?.filter((b) => (b.productCount ?? 0) > 0)
            .map((b) => (
              <li key={b.id}>
                <label className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-1.5 text-[14px] text-navy-800 hover:bg-sky-soft">
                  <input type="checkbox" checked={selectedBrands.includes(b.slug)} onChange={() => toggleBrand(b.slug)} className="size-4 rounded accent-primary-600" />
                  <span className="flex-1">{b.name}</span>
                  <span className="text-xs text-subtle">{b.productCount}</span>
                </label>
              </li>
            ))}
        </ul>
      </div>

      <div>
        {showPrices && (<>
        <h3 className="mb-3 font-display text-[13px] font-bold tracking-wide text-navy-900 uppercase">{t('catalog.price')}</h3>
        <form
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault();
            update({ min: priceDraft.min, max: priceDraft.max });
            setFiltersOpen(false);
          }}
        >
          <div className="flex items-center gap-2">
            <input className="input !h-10 !px-3 !text-sm" inputMode="numeric" placeholder={t('catalog.min')} value={priceDraft.min} onChange={(e) => setPriceDraft((d) => ({ ...d, min: e.target.value.replace(/\D/g, '') }))} />
            <span className="text-subtle">–</span>
            <input className="input !h-10 !px-3 !text-sm" inputMode="numeric" placeholder={t('catalog.max')} value={priceDraft.max} onChange={(e) => setPriceDraft((d) => ({ ...d, max: e.target.value.replace(/\D/g, '') }))} />
          </div>
          <button type="submit" className="btn-solid h-10 w-full">
            {t('catalog.apply')}
          </button>
        </form>
        </>)}
      </div>

      <label className="flex cursor-pointer items-center gap-3 text-[14px] text-navy-800">
        <input type="checkbox" checked={inStock} onChange={(e) => update({ inStock: e.target.checked ? '1' : null })} className="size-4 accent-primary-600" />
        {t('catalog.inStockOnly')}
      </label>
    </div>
  );

  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs
        items={[
          { label: t('nav.home'), to: '/' },
          { label: t('nav.products'), to: currentCategory || q ? '/produits' : undefined },
          ...(currentCategory ? [{ label: pick(currentCategory.name) }] : []),
        ]}
      />
      <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-[30px] leading-tight font-extrabold tracking-[-0.02em] sm:text-[38px]">{title}</h1>
          {currentCategory && <p className="mt-2 max-w-2xl text-[15px] text-muted">{pick(currentCategory.description)}</p>}
          <p className="mt-1 text-sm text-muted">{list.data ? (total === 1 ? t('catalog.oneResult') : t('catalog.results', { n: total })) : ' '}</p>
        </div>
        <div className="flex items-center gap-3">
          <button type="button" onClick={() => setFiltersOpen(true)} className="btn-outline !h-11 !px-5 !text-sm lg:hidden">
            <SlidersHorizontal className="size-4" /> {t('catalog.filters')}
          </button>
          <label className="flex items-center gap-2 text-sm text-muted">
            <span className="hidden sm:inline">{t('catalog.sortBy')}</span>
            <select className="input !h-11 !w-auto !text-sm" value={sort} onChange={(e) => update({ sort: e.target.value })}>
              {SORTS.filter((s) => showPrices || !s.value.startsWith('price')).map((s) => (
                <option key={s.value} value={s.value}>
                  {t(s.key)}
                </option>
              ))}
            </select>
          </label>
        </div>
      </div>

      <div className="grid gap-8 lg:grid-cols-[260px_1fr]">
        <aside className="hidden lg:block">
          <div className="card sticky top-[96px] p-5">{filters}</div>
        </aside>

        <div>
          {activeFilters.length > 0 && (
            <div className="mb-5 flex flex-wrap items-center gap-2">
              {activeFilters.map((f) => (
                <button key={f.label} type="button" onClick={f.clear} className="pill gap-1.5 !bg-white hover:!border-primary-400">
                  {f.label} <X className="size-3.5" />
                </button>
              ))}
              <Link to={categorySlug ? `/categories/${categorySlug}` : '/produits'} className="text-[13px] font-semibold text-muted hover:text-primary-600">
                {t('catalog.reset')}
              </Link>
            </div>
          )}
          {list.isError ? (
            <ErrorState onRetry={() => list.refetch()} />
          ) : list.isLoading ? (
            <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:gap-5">
              {Array.from({ length: 6 }, (_, i) => (
                <ProductCardSkeleton key={i} />
              ))}
            </div>
          ) : total === 0 ? (
            <EmptyState icon={<SearchX className="size-7" />} title={t('catalog.empty')} text={t('catalog.emptyHint')} action={<Link to="/produits" className="btn-primary">{t('catalog.reset')}</Link>} />
          ) : (
            <>
              <div className={cx('grid grid-cols-2 gap-4 md:grid-cols-3 lg:gap-5', list.isFetching && 'opacity-60 transition-opacity')}>
                {list.data!.items.map((p) => (
                  <ProductCard key={p.id} product={p} />
                ))}
              </div>
              <Pagination
                page={page}
                pages={list.data!.pages}
                onChange={(p) => {
                  update({ page: String(p) }, true);
                  window.scrollTo({ top: 0, behavior: 'smooth' });
                }}
              />
            </>
          )}
        </div>
      </div>

      {filtersOpen && (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true">
          <div className="absolute inset-0 bg-navy-950/40 backdrop-blur-sm" onClick={() => setFiltersOpen(false)} />
          <div className="absolute inset-y-0 start-0 w-[86%] max-w-sm overflow-y-auto bg-white p-6 shadow-2xl">
            <div className="mb-6 flex items-center justify-between">
              <h2 className="text-xl font-bold">{t('catalog.filters')}</h2>
              <button type="button" onClick={() => setFiltersOpen(false)} className="flex size-10 items-center justify-center rounded-full bg-sky-soft" aria-label={t('catalog.close')}>
                <X className="size-5" />
              </button>
            </div>
            <div onClick={(e) => (e.target as HTMLElement).closest('a') && setFiltersOpen(false)}>{filters}</div>
          </div>
        </div>
      )}
    </div>
  );
}
