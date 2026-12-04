import { Link } from 'react-router-dom';
import { Check } from 'lucide-react';
import { useI18n } from '@/i18n';
import { cx, formatDate } from '@/lib/format';
import type { Order, OrderStatus } from '@/lib/types';
import { Price } from './ui';

const FLOW: OrderStatus[] = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];

export const STATUS_STYLE: Record<OrderStatus, string> = {
  pending: 'bg-amber-50 text-amber-700 ring-amber-200',
  confirmed: 'bg-primary-100 text-primary-700 ring-primary-300',
  processing: 'bg-navy-800 text-white ring-navy-700',
  shipped: 'bg-primary-50 text-primary-700 ring-primary-200',
  delivered: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  cancelled: 'bg-red-50 text-red-600 ring-red-200',
};

export function StatusBadge({ status }: { status: OrderStatus }) {
  const { t } = useI18n();
  return <span className={cx('inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset', STATUS_STYLE[status])}>{t(`order.statuses.${status}`)}</span>;
}

export function OrderTimeline({ order }: { order: Order }) {
  const { t } = useI18n();
  if (order.status === 'cancelled') return <StatusBadge status="cancelled" />;
  const current = FLOW.indexOf(order.status);
  return (
    <ol className="flex items-start">
      {FLOW.map((s, i) => (
        <li key={s} className="relative flex flex-1 flex-col items-center text-center">
          {i > 0 && <span className={cx('absolute top-4 end-1/2 h-0.5 w-full', i <= current ? 'bg-primary-500' : 'bg-line')} />}
          <span className={cx('relative z-10 flex size-8 items-center justify-center rounded-full text-xs font-bold', i <= current ? 'bg-primary-600 text-white' : 'bg-white text-subtle ring-2 ring-line')}>
            {i <= current ? <Check className="size-4" /> : i + 1}
          </span>
          <span className={cx('mt-2 text-[11.5px] leading-tight sm:text-xs', i <= current ? 'font-semibold text-navy-900' : 'text-muted')}>{t(`order.statuses.${s}`)}</span>
        </li>
      ))}
    </ol>
  );
}

export function OrderDetails({ order }: { order: Order }) {
  const { t, lang } = useI18n();
  return (
    <div className="space-y-6">
      <div className="grid gap-4 rounded-2xl bg-sky-soft p-5 text-sm sm:grid-cols-4">
        <div>
          <p className="text-muted">{t('order.number')}</p>
          <p className="mt-1 font-display font-bold text-navy-900" dir="ltr">
            {order.number}
          </p>
        </div>
        <div>
          <p className="text-muted">{t('order.date')}</p>
          <p className="mt-1 font-semibold text-navy-900">{formatDate(order.createdAt, lang, true)}</p>
        </div>
        <div>
          <p className="text-muted">{t('order.payment')}</p>
          <p className="mt-1 font-semibold text-navy-900">{t(`order.methods.${order.paymentMethod}`)}</p>
        </div>
        <div>
          <p className="text-muted">{t('order.total')}</p>
          <Price amount={order.total} className="mt-1 block font-display font-bold text-primary-600" />
        </div>
      </div>

      <div className="py-2">
        <OrderTimeline order={order} />
      </div>

      <div>
        <h3 className="mb-3 font-display font-bold">{t('order.items')}</h3>
        <ul className="divide-y divide-line rounded-2xl border border-line bg-white">
          {order.items.map((i) => (
            <li key={i.id} className="flex items-center gap-4 p-4">
              <span className="flex size-14 shrink-0 items-center justify-center rounded-xl bg-sky-soft p-1.5">{i.image && <img src={i.image} alt="" className="max-h-full max-w-full object-contain mix-blend-multiply" />}</span>
              <span className="min-w-0 flex-1">
                {i.slug ? (
                  <Link to={`/produit/${i.slug}`} className="line-clamp-2 text-sm font-medium text-navy-900 hover:text-primary-600">
                    {i.name}
                  </Link>
                ) : (
                  <span className="text-sm font-medium text-navy-900">{i.name}</span>
                )}
                <span className="mt-0.5 block text-xs text-muted" dir="ltr">
                  {i.quantity} × {i.unitPrice.toLocaleString('fr-FR')} DA
                </span>
              </span>
              <Price amount={i.lineTotal} className="font-semibold text-navy-900" />
            </li>
          ))}
        </ul>
        <dl className="ms-auto mt-4 max-w-xs space-y-2 text-sm">
          <div className="flex justify-between">
            <dt className="text-muted">{t('cart.subtotal')}</dt>
            <dd>
              <Price amount={order.subtotal} />
            </dd>
          </div>
          <div className="flex justify-between">
            <dt className="text-muted">{t('cart.shipping')}</dt>
            <dd>{order.shippingFee === 0 ? t('cart.free') : <Price amount={order.shippingFee} />}</dd>
          </div>
          <div className="flex justify-between border-t border-line pt-2 text-base font-bold text-navy-900">
            <dt>{t('cart.grandTotal')}</dt>
            <dd>
              <Price amount={order.total} />
            </dd>
          </div>
        </dl>
      </div>

      <div className="rounded-2xl border border-line bg-white p-5 text-sm">
        <h3 className="mb-2 font-display font-bold">{t('order.shippingTo')}</h3>
        <p className="text-navy-900">{order.customer.fullName}</p>
        <p className="text-muted" dir="ltr">
          {order.customer.phone}
        </p>
        <p className="mt-1 text-muted">
          {order.shipping.address}
          {order.shipping.commune ? `, ${order.shipping.commune}` : ''} — {order.shipping.wilaya} ({order.shipping.country})
        </p>
      </div>
    </div>
  );
}
