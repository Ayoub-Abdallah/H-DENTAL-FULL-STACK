import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useMutation } from '@tanstack/react-query';
import { PackageSearch } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api } from '@/lib/api';
import type { Order } from '@/lib/types';
import { OrderDetails } from '@/components/OrderView';
import { Breadcrumbs, Field, PageHeader, Spinner, useTitle } from '@/components/ui';

export default function TrackOrder() {
  const { t } = useI18n();
  useTitle(t('order.trackTitle'));
  const [params] = useSearchParams();
  const [number, setNumber] = useState(params.get('number') ?? '');
  const [phone, setPhone] = useState('');
  const track = useMutation({ mutationFn: () => api<Order>(`/orders/track/${encodeURIComponent(number.trim())}?phone=${encodeURIComponent(phone)}`) });
  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (number.trim() && phone.trim()) track.mutate();
  };
  return (
    <div className="container-x max-w-4xl pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('order.trackTitle') }]} />
      <PageHeader title={t('order.trackTitle')} subtitle={t('order.trackText')} />
      <form onSubmit={submit} className="card grid gap-4 p-6 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <Field label={t('order.number')}>
          <input className="input uppercase" dir="ltr" placeholder="HD-250101-12345" value={number} onChange={(e) => setNumber(e.target.value)} required />
        </Field>
        <Field label={t('checkout.phone')}>
          <input className="input" dir="ltr" type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} required />
        </Field>
        <button type="submit" className="btn-primary !h-12" disabled={track.isPending}>
          {track.isPending ? <Spinner className="size-4 text-white" /> : <PackageSearch className="size-5" />}
          {t('order.track')}
        </button>
      </form>
      {track.isError && <p className="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-600">{t('order.notFound')}</p>}
      {track.data && (
        <div className="card mt-6 p-6 sm:p-8">
          <OrderDetails order={track.data} />
        </div>
      )}
    </div>
  );
}
