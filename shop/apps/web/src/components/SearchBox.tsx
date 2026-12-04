import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Search } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api, qs } from '@/lib/api';
import { cx } from '@/lib/format';
import type { Brand, Category, Product } from '@/lib/types';
import { Price } from './ui';

interface Suggest {
  products: Product[];
  categories: Category[];
  brands: Brand[];
}

function useDebounced<T>(value: T, ms = 220): T {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), ms);
    return () => clearTimeout(id);
  }, [value, ms]);
  return v;
}

export function SearchBox({ className, onDone }: { className?: string; onDone?: () => void }) {
  const { t, pick } = useI18n();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [q, setQ] = useState(params.get('q') ?? '');
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLFormElement>(null);
  const dq = useDebounced(q.trim());

  const { data } = useQuery({
    queryKey: ['suggest', dq],
    queryFn: () => api<Suggest>(`/search/suggest${qs({ q: dq })}`),
    enabled: dq.length >= 2,
    staleTime: 60_000,
  });

  useEffect(() => {
    const close = (e: MouseEvent) => ref.current && !ref.current.contains(e.target as Node) && setOpen(false);
    document.addEventListener('mousedown', close);
    return () => document.removeEventListener('mousedown', close);
  }, []);

  const go = (to: string) => {
    setOpen(false);
    onDone?.();
    navigate(to);
  };

  const hasResults = !!data && (data.products.length || data.categories.length || data.brands.length);

  return (
    <form
      ref={ref}
      role="search"
      className={cx('relative', className)}
      onSubmit={(e) => {
        e.preventDefault();
        go(`/produits${qs({ q: q.trim() })}`);
      }}
    >
      <Search className="pointer-events-none absolute start-4 top-1/2 size-[17px] -translate-y-1/2 text-primary-600" strokeWidth={2.2} />
      <input
        type="search"
        value={q}
        onChange={(e) => {
          setQ(e.target.value);
          setOpen(true);
        }}
        onFocus={() => setOpen(true)}
        placeholder={t('nav.searchPlaceholder')}
        aria-label={t('nav.searchPlaceholder')}
        className="h-[44px] w-full rounded-full border border-white bg-white ps-11 pe-4 text-[13px] text-navy-900 shadow-[0_8px_24px_-12px_rgba(15,150,199,0.35)] outline-none placeholder:text-[#8ea2c8] focus:border-primary-200 [&::-webkit-search-cancel-button]:hidden"
      />
      {open && dq.length >= 2 && (
        <div className="absolute inset-x-0 top-[calc(100%+8px)] z-50 min-w-[320px] overflow-hidden rounded-2xl border border-line bg-white shadow-[var(--shadow-card-hover)]">
          {!hasResults ? (
            <p className="px-4 py-5 text-sm text-muted">{t('catalog.empty')}</p>
          ) : (
            <div className="max-h-[70vh] overflow-y-auto py-2">
              {data!.products.length > 0 && (
                <div>
                  <p className="px-4 pt-2 pb-1 text-[11px] font-semibold tracking-wider text-subtle uppercase">{t('catalog.suggestProducts')}</p>
                  {data!.products.map((p) => (
                    <button type="button" key={p.id} onClick={() => go(`/produit/${p.slug}`)} className="flex w-full items-center gap-3 px-4 py-2 text-start transition hover:bg-sky-soft">
                      <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-sky-soft">
                        {p.image && <img src={p.image} alt="" className="max-h-9 max-w-9 object-contain mix-blend-multiply" />}
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="line-clamp-1 text-[13.5px] text-navy-900">{pick(p.name)}</span>
                        <Price amount={p.price} className="text-[12.5px] font-semibold text-primary-600" />
                      </span>
                    </button>
                  ))}
                </div>
              )}
              {(data!.categories.length > 0 || data!.brands.length > 0) && (
                <div className="flex flex-wrap gap-2 border-t border-line px-4 pt-3 pb-2">
                  {data!.categories.map((c) => (
                    <Link key={`c${c.id}`} to={`/categories/${c.slug}`} onClick={() => setOpen(false)} className="pill !text-[12px]">
                      {pick(c.name)}
                    </Link>
                  ))}
                  {data!.brands.map((b) => (
                    <Link key={`b${b.id}`} to={`/produits?brand=${b.slug}`} onClick={() => setOpen(false)} className="rounded-full border border-line px-3 py-1 text-[12px] font-semibold text-navy-800 hover:border-primary-300">
                      {b.name}
                    </Link>
                  ))}
                </div>
              )}
              <button type="submit" className="mt-1 w-full border-t border-line px-4 py-3 text-start text-[13px] font-semibold text-primary-600 hover:bg-sky-soft">
                {t('catalog.seeAllResults')} →
              </button>
            </div>
          )}
        </div>
      )}
    </form>
  );
}
