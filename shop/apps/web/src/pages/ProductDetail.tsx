import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BadgeCheck, ShoppingCart, Star, Truck, Wallet } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api, ApiError } from '@/lib/api';
import { cx, formatDate } from '@/lib/format';
import type { ProductDetail as TProductDetail, Review } from '@/lib/types';
import { useAuth } from '@/store/auth';
import { useToast } from '@/store/toast';
import { ProductBadge, ProductCard, useAddToCart, WishlistButton } from '@/components/ProductCard';
import { Breadcrumbs, PageLoader, Price, QuantityInput, SectionHeading, Stars, useTitle } from '@/components/ui';
import NotFound from './NotFound';
import { ProductPlaceholder } from '@/components/Logo';

export default function ProductDetail() {
  const { slug = '' } = useParams();
  const { t, pick, lang } = useI18n();
  const navigate = useNavigate();
  const addToCart = useAddToCart();
  const [qty, setQty] = useState(1);
  const [active, setActive] = useState(0);
  const [tab, setTab] = useState<'description' | 'specs' | 'reviews'>('description');

  const { data: p, isLoading, error } = useQuery({
    queryKey: ['product', slug],
    queryFn: () => api<TProductDetail>(`/products/${encodeURIComponent(slug)}`),
  });
  useTitle(p ? pick(p.name) : undefined);
  useEffect(() => {
    setQty(1);
    setActive(0);
    setTab('description');
  }, [slug]);

  if (isLoading) return <PageLoader />;
  if ((error as ApiError)?.status === 404 || !p) return <NotFound />;

  const out = p.stock <= 0;
  const images = p.images.length ? p.images : [];

  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs
        items={[
          { label: t('nav.home'), to: '/' },
          { label: t('nav.products'), to: '/produits' },
          ...(p.category ? [{ label: pick(p.category.name), to: `/categories/${p.category.slug}` }] : []),
          { label: pick(p.name) },
        ]}
      />

      <div className="grid gap-10 lg:grid-cols-[1.05fr_1fr] lg:gap-14">
        {/* Gallery */}
        <div>
          <div className="card relative flex aspect-square items-center justify-center overflow-hidden bg-gradient-to-b from-[#f7f9fd] to-[#eef3fa] p-10">
            <div className="absolute inset-x-5 top-5 flex justify-between">
              <ProductBadge badge={p.badge} className="!px-3 !py-1 !text-[12px]" />
              <WishlistButton productId={p.id} className="ms-auto size-10 bg-sky-soft" />
            </div>
            {images[active] ? <img src={images[active]} alt={pick(p.name)} className="max-h-full max-w-full object-contain mix-blend-multiply" /> : <ProductPlaceholder />}
          </div>
          {images.length > 1 && (
            <div className="mt-4 flex gap-3 overflow-x-auto">
              {images.map((src, i) => (
                <button key={src + i} type="button" onClick={() => setActive(i)} className={cx('card flex size-20 shrink-0 items-center justify-center p-2 transition', i === active ? 'ring-2 ring-primary-500' : 'opacity-70 hover:opacity-100')}>
                  <img src={src} alt="" className="max-h-full max-w-full object-contain mix-blend-multiply" />
                </button>
              ))}
            </div>
          )}
        </div>

        {/* Info */}
        <div>
          {p.brand && (
            <Link to={`/produits?brand=${p.brand.slug}`} className="pill mb-3">
              {p.brand.name}
            </Link>
          )}
          <h1 className="text-[28px] leading-[1.2] font-extrabold tracking-[-0.02em] sm:text-[34px]">{pick(p.name)}</h1>
          <div className="mt-3 flex flex-wrap items-center gap-3 text-sm text-muted">
            {p.reviewCount > 0 && (
              <>
                <Stars value={p.rating} size="md" />
                <button type="button" onClick={() => setTab('reviews')} className="hover:text-primary-600" dir="ltr">
                  {p.rating.toFixed(1)} ({p.reviewCount} {t('product.reviews')})
                </button>
                <span className="text-line-strong">|</span>
              </>
            )}
            <span>
              {t('product.sku')} <span className="font-medium text-navy-800">{p.sku}</span>
            </span>
          </div>
          {pick(p.short) && <p className="mt-5 text-[15.5px] leading-7 text-ink">{pick(p.short)}</p>}

          <div className="mt-6 flex flex-wrap items-end gap-3">
            <Price amount={p.price} className="font-display text-[36px] leading-none font-extrabold text-primary-600" />
            {p.price !== null && p.compareAtPrice && p.compareAtPrice > p.price && (
              <>
                <Price amount={p.compareAtPrice} className="pb-1 text-lg text-subtle line-through" />
                <span className="mb-1 rounded-full bg-orange-50 px-2.5 py-0.5 text-xs font-semibold text-orange-600">
                  {t('product.save', { amount: `${(p.compareAtPrice - p.price).toLocaleString('fr-FR')} DA` })}
                </span>
              </>
            )}
          </div>
          {p.unit && (
            <p className="mt-2 text-sm text-muted">
              {t('product.unit')} : <span className="font-medium text-navy-800">{p.unit}</span>
            </p>
          )}

          <p className={cx('mt-4 inline-flex items-center gap-2 text-sm font-semibold', out ? 'text-red-500' : p.stock <= 10 ? 'text-orange-500' : 'text-emerald-600')}>
            <span className={cx('size-2 rounded-full', out ? 'bg-red-500' : p.stock <= 10 ? 'bg-orange-400' : 'bg-emerald-500')} />
            {out ? t('product.outOfStock') : p.stock <= 10 ? t('product.lowStock', { n: p.stock }) : t('product.inStock')}
          </p>

          <div className="mt-6 flex flex-wrap items-center gap-3">
            <QuantityInput value={qty} onChange={setQty} max={p.stock || 1} />
            <button type="button" className="btn-primary !h-12 flex-1 !rounded-xl whitespace-nowrap sm:flex-none sm:!px-10" disabled={out} onClick={() => addToCart(p, qty)}>
              <ShoppingCart className="size-5" />
              {t('product.addToCart')}
            </button>
            <button
              type="button"
              className="btn-outline !h-12 w-full !rounded-xl whitespace-nowrap sm:w-auto"
              disabled={out}
              onClick={() => {
                addToCart(p, qty);
                navigate('/commande');
              }}
            >
              {t('product.buyNow')}
            </button>
          </div>

          <ul className="mt-8 grid gap-3 rounded-2xl border border-line bg-white/70 p-5 text-sm text-navy-800 sm:grid-cols-1">
            <li className="flex items-center gap-3">
              <Truck className="size-5 text-primary-500" /> {t('product.deliveryInfo')}
            </li>
            <li className="flex items-center gap-3">
              <Wallet className="size-5 text-primary-500" /> {t('product.paymentInfo')}
            </li>
            <li className="flex items-center gap-3">
              <BadgeCheck className="size-5 text-primary-500" /> {t('product.authenticInfo')}
            </li>
          </ul>

          <dl className="mt-6 grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
            {p.category && (
              <>
                <dt className="text-muted">{t('product.category')}</dt>
                <dd>
                  <Link to={`/categories/${p.category.slug}`} className="font-medium text-primary-600 hover:underline">
                    {pick(p.category.name)}
                  </Link>
                </dd>
              </>
            )}
            {p.brand && (
              <>
                <dt className="text-muted">{t('product.brand')}</dt>
                <dd className="font-medium text-navy-800">{p.brand.name}</dd>
              </>
            )}
          </dl>
        </div>
      </div>

      {/* Tabs */}
      <div className="mt-16">
        <div className="flex gap-1 overflow-x-auto border-b border-line" role="tablist">
          {(
            [
              ['description', t('product.description')],
              ['specs', t('product.specs')],
              ['reviews', `${t('product.reviewsTab')} (${p.reviewCount})`],
            ] as const
          ).map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={tab === key}
              onClick={() => setTab(key)}
              className={cx('relative px-5 py-3.5 font-display text-[15px] font-semibold whitespace-nowrap transition', tab === key ? 'text-primary-600' : 'text-muted hover:text-navy-800')}
            >
              {label}
              {tab === key && <span className="absolute inset-x-3 -bottom-px h-[3px] rounded-full bg-primary-600" />}
            </button>
          ))}
        </div>
        <div className="card mt-6 p-6 sm:p-8">
          {tab === 'description' && (
            <div className="prose-hd max-w-3xl text-[15px] text-ink">
              {(pick(p.description) || pick(p.short)).split(/\n+/).map((para, i) => (
                <p key={i}>{para}</p>
              ))}
            </div>
          )}
          {tab === 'specs' &&
            (p.specs.length ? (
              <table className="w-full max-w-2xl text-[14.5px]">
                <tbody>
                  {p.specs.map((s, i) => (
                    <tr key={i} className="border-b border-line last:border-0">
                      <th className="w-1/3 py-3 pe-4 text-start font-medium text-muted">{pick(s.label)}</th>
                      <td className="py-3 text-navy-900">{s.value}</td>
                    </tr>
                  ))}
                  {p.unit && (
                    <tr>
                      <th className="py-3 pe-4 text-start font-medium text-muted">{t('product.unit')}</th>
                      <td className="py-3 text-navy-900">{p.unit}</td>
                    </tr>
                  )}
                </tbody>
              </table>
            ) : (
              <p className="text-muted">—</p>
            ))}
          {tab === 'reviews' && <Reviews productId={p.id} slug={p.slug} reviews={p.reviews} lang={lang} />}
        </div>
      </div>

      {p.related.length > 0 && (
        <section className="mt-16">
          <SectionHeading title={t('product.related')} />
          <div className="mt-6 grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4 lg:gap-5">
            {p.related.slice(0, 4).map((r) => (
              <ProductCard key={r.id} product={r} />
            ))}
          </div>
        </section>
      )}
    </div>
  );
}

function Reviews({ productId, slug, reviews, lang }: { productId: number; slug: string; reviews: Review[]; lang: 'fr' | 'ar' | 'en' }) {
  const { t } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const qc = useQueryClient();
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');
  const submit = useMutation({
    mutationFn: () => api<Review[]>(`/products/${productId}/reviews`, { method: 'POST', json: { rating, comment: comment || undefined } }),
    onSuccess: () => {
      toast({ kind: 'success', message: t('product.reviewThanks') });
      setComment('');
      qc.invalidateQueries({ queryKey: ['product', slug] });
    },
    onError: () => toast({ kind: 'error', message: t('common.error') }),
  });
  return (
    <div className="grid gap-10 lg:grid-cols-[1fr_360px]">
      <div className="space-y-5">
        {reviews.length === 0 && <p className="text-muted">{t('product.noReviews')}</p>}
        {reviews.map((r) => (
          <div key={r.id} className="border-b border-line pb-5 last:border-0">
            <div className="flex items-center gap-3">
              <span className="flex size-9 items-center justify-center rounded-full bg-primary-50 font-display text-sm font-bold text-primary-600">{r.author.charAt(0)}</span>
              <div>
                <p className="font-display text-sm font-semibold text-navy-900">{r.author}</p>
                <p className="text-xs text-muted">{formatDate(r.createdAt, lang)}</p>
              </div>
              <span className="ms-auto">
                <Stars value={r.rating} size="md" />
              </span>
            </div>
            {r.comment && <p className="mt-3 text-[14.5px] leading-6 text-ink">{r.comment}</p>}
          </div>
        ))}
      </div>
      <div className="rounded-2xl bg-sky-soft p-5">
        <h3 className="font-display text-lg font-bold">{t('product.writeReview')}</h3>
        {!user ? (
          <p className="mt-3 text-sm text-muted">
            <Link to="/connexion" className="font-semibold text-primary-600 hover:underline">
              {t('nav.login')}
            </Link>{' '}
            — {t('product.loginToReview')}
          </p>
        ) : (
          <form
            className="mt-4 space-y-4"
            onSubmit={(e) => {
              e.preventDefault();
              submit.mutate();
            }}
          >
            <div>
              <span className="label">{t('product.yourRating')}</span>
              <div className="flex gap-1" dir="ltr">
                {[1, 2, 3, 4, 5].map((n) => (
                  <button key={n} type="button" onClick={() => setRating(n)} aria-label={`${n}`}>
                    <Star className={cx('size-7 transition', n <= rating ? 'text-star' : 'text-line-strong')} fill="currentColor" strokeWidth={0} />
                  </button>
                ))}
              </div>
            </div>
            <label className="block">
              <span className="label">{t('product.yourComment')}</span>
              <textarea className="input" rows={4} maxLength={2000} value={comment} onChange={(e) => setComment(e.target.value)} />
            </label>
            <button type="submit" className="btn-solid h-11 w-full" disabled={submit.isPending}>
              {t('product.submitReview')}
            </button>
          </form>
        )}
      </div>
    </div>
  );
}
