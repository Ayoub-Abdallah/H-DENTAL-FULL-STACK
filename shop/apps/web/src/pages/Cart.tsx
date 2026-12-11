import { Link } from 'react-router-dom';
import { AlertTriangle, ShoppingBag, Trash2, Truck } from 'lucide-react';
import { useI18n } from '@/i18n';
import { formatDA } from '@/lib/format';
import { useSettings } from '@/lib/settings';
import { useQuote } from '@/lib/useQuote';
import { useCart } from '@/store/cart';
import { Arrow, Breadcrumbs, EmptyState, PageHeader, Price, QuantityInput, Spinner, useTitle } from '@/components/ui';
import { ProductPlaceholder } from '@/components/Logo';

/** Shown in the cart and at checkout when the shop hides its prices. */
export function PricesOnRequestNote() {
  const { t } = useI18n();
  const { data: s } = useSettings();
  if (s?.show_prices !== '0') return null;
  return <p className="rounded-2xl border border-primary-100 bg-primary-50/60 p-4 text-sm font-medium text-navy-800">{t('price.confirmedByTeam')}</p>;
}

export function FreeShippingBar({ subtotal }: { subtotal: number }) {
  const { t, lang } = useI18n();
  const { data: s } = useSettings();
  const threshold = Number(s?.free_shipping_threshold ?? 0);
  if (!threshold || s?.show_prices === '0') return null;
  const left = Math.max(threshold - subtotal, 0);
  const pct = Math.min((subtotal / threshold) * 100, 100);
  return (
    <div className="rounded-2xl border border-primary-100 bg-primary-50/60 p-4">
      <p className="flex items-center gap-2 text-sm font-medium text-navy-800">
        <Truck className="size-4 text-primary-600" />
        {left > 0 ? t('cart.freeShippingLeft', { amount: formatDA(left, lang) }) : t('cart.freeShippingReached')}
      </p>
      <div className="mt-2.5 h-2 overflow-hidden rounded-full bg-white">
        <div className="h-full rounded-full bg-gradient-to-r from-primary-400 to-primary-600 transition-all duration-500" style={{ width: `${pct}%` }} />
      </div>
    </div>
  );
}

export default function Cart() {
  const { t, pick } = useI18n();
  useTitle(t('cart.title'));
  const cart = useCart();
  const { quote, isFetching, adjusted } = useQuote();

  if (cart.items.length === 0) {
    return (
      <div className="container-x pt-4 pb-20">
        <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('cart.title') }]} />
        <EmptyState
          icon={<ShoppingBag className="size-7" />}
          title={t('cart.empty')}
          text={t('cart.emptyText')}
          action={
            <Link to="/produits" className="btn-primary">
              {t('cart.continue')}
              <Arrow />
            </Link>
          }
        />
      </div>
    );
  }

  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('cart.title') }]} />
      <PageHeader title={t('cart.title')} subtitle={t('cart.items', { n: cart.count })} />
      {adjusted && (
        <p className="mb-5 flex items-center gap-2 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-700">
          <AlertTriangle className="size-4" /> {t('cart.updated')}
        </p>
      )}
      <div className="grid gap-8 lg:grid-cols-[1fr_380px]">
        <div className="card divide-y divide-line">
          {cart.items.map((item) => (
            <div key={item.productId} className="flex gap-4 p-4 sm:p-5">
              <Link to={`/produit/${item.slug}`} className="flex size-24 shrink-0 items-center justify-center rounded-xl bg-sky-soft p-2">
                {item.image ? <img src={item.image} alt="" className="max-h-full max-w-full object-contain mix-blend-multiply" /> : <ProductPlaceholder />}
              </Link>
              <div className="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-center">
                <div className="min-w-0 flex-1">
                  <Link to={`/produit/${item.slug}`} className="line-clamp-2 font-medium text-navy-900 hover:text-primary-600">
                    {pick(item.name)}
                  </Link>
                  <Price amount={item.price} className="mt-1 block text-sm text-muted" />
                  {item.stock > 0 && item.stock <= 10 && <p className="mt-1 text-xs text-orange-500">{t('cart.onlyLeft', { n: item.stock })}</p>}
                </div>
                <div className="flex items-center justify-between gap-4 sm:justify-end">
                  <QuantityInput size="sm" value={item.quantity} max={item.stock || undefined} onChange={(v) => cart.setQuantity(item.productId, v)} />
                  <Price amount={item.price * item.quantity} className="w-28 text-end font-display font-bold text-navy-900" />
                  <button type="button" onClick={() => cart.remove(item.productId)} className="flex size-9 items-center justify-center rounded-full text-muted transition hover:bg-red-50 hover:text-red-500" aria-label={t('cart.remove')}>
                    <Trash2 className="size-[18px]" />
                  </button>
                </div>
              </div>
            </div>
          ))}
        </div>

        <aside className="space-y-4">
          <div className="card sticky top-[96px] p-6">
            <h2 className="text-lg font-bold">{t('cart.summary')}</h2>
            <dl className="mt-5 space-y-3 text-[15px]">
              <div className="flex justify-between">
                <dt className="text-muted">{t('cart.subtotal')}</dt>
                <dd>
                  <Price amount={quote?.subtotal ?? cart.subtotal} className="font-semibold text-navy-900" />
                </dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-muted">{t('cart.shipping')}</dt>
                <dd className="font-semibold text-navy-900">
                  {quote ? quote.shippingFee === 0 ? <span className="text-emerald-600">{t('cart.free')}</span> : <Price amount={quote.shippingFee} /> : isFetching ? <Spinner className="size-4" /> : '—'}
                </dd>
              </div>
              <div className="flex justify-between border-t border-line pt-4 text-lg">
                <dt className="font-display font-bold text-navy-900">{t('cart.grandTotal')}</dt>
                <dd>
                  <Price amount={quote?.total ?? cart.subtotal} className="font-display font-extrabold text-primary-600" />
                </dd>
              </div>
            </dl>
            <div className="mt-5">
              <FreeShippingBar subtotal={quote?.subtotal ?? cart.subtotal} />
              <PricesOnRequestNote />
            </div>
            <Link to="/commande" className="btn-primary mt-5 w-full">
              {t('cart.checkout')}
              <Arrow />
            </Link>
            <Link to="/produits" className="mt-3 block text-center text-sm font-semibold text-primary-600 hover:underline">
              {t('cart.continue')}
            </Link>
          </div>
        </aside>
      </div>
    </div>
  );
}
