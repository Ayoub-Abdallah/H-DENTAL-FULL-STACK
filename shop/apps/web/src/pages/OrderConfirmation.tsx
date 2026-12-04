import { Link, useLocation, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2 } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api } from '@/lib/api';
import type { Order } from '@/lib/types';
import { useAuth } from '@/store/auth';
import { useSettings } from '@/lib/settings';
import { OrderDetails } from '@/components/OrderView';
import { Arrow, PageLoader, useTitle } from '@/components/ui';
import { LAST_ORDER_KEY } from './Checkout';
import NotFound from './NotFound';

export default function OrderConfirmation() {
  const { number = '' } = useParams();
  const { t } = useI18n();
  const { user } = useAuth();
  const { data: s } = useSettings();
  const location = useLocation();
  useTitle(t('order.thanks'));

  const fromState = (location.state as { order?: Order } | null)?.order;
  const fromSession = (() => {
    try {
      const o = JSON.parse(sessionStorage.getItem(LAST_ORDER_KEY) ?? 'null') as Order | null;
      return o?.number === number ? o : undefined;
    } catch {
      return undefined;
    }
  })();
  const initial = fromState ?? fromSession;
  const { data: order, isLoading } = useQuery({
    queryKey: ['my-order', number],
    queryFn: () => api<Order>(`/me/orders/${number}`),
    enabled: !initial && !!user,
    initialData: initial,
  });

  if (isLoading) return <PageLoader />;
  if (!order) return <NotFound />;

  return (
    <div className="container-x max-w-4xl pt-8 pb-20">
      <div className="card p-6 sm:p-10">
        <div className="mb-8 text-center">
          <span className="mx-auto mb-5 flex size-20 items-center justify-center rounded-full bg-emerald-50 text-emerald-500">
            <CheckCircle2 className="size-11" />
          </span>
          <h1 className="text-3xl font-extrabold">{t('order.thanks')}</h1>
          <p className="mt-3 text-[15px] text-ink">{t('order.received', { number: order.number })}</p>
          <p className="mt-1 text-[15px] text-muted">{t('order.callYou')}</p>
          {order.paymentMethod === 'bank_transfer' && s?.bank_details && <p className="mx-auto mt-4 max-w-lg rounded-xl bg-primary-50 px-4 py-3 text-sm text-navy-800">{s.bank_details}</p>}
        </div>
        <OrderDetails order={order} />
        <div className="mt-8 flex flex-wrap justify-center gap-4">
          <Link to="/produits" className="btn-primary">
            {t('order.backToShop')}
            <Arrow />
          </Link>
          {user ? (
            <Link to="/compte/commandes" className="btn-outline">
              {t('order.viewOrders')}
            </Link>
          ) : (
            <Link to={`/suivi?number=${order.number}`} className="btn-outline">
              {t('nav.trackOrder')}
            </Link>
          )}
        </div>
      </div>
    </div>
  );
}
