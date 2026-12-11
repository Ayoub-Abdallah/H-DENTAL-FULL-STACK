import { useEffect, useState, type FormEvent } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Banknote, Building2, Lock } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api, ApiError } from '@/lib/api';
import { cx } from '@/lib/format';
import type { Order } from '@/lib/types';
import { useQuote } from '@/lib/useQuote';
import { WILAYAS, wilayaValue } from '@/lib/wilayas';
import { useAuth } from '@/store/auth';
import { useCart } from '@/store/cart';
import { useToast } from '@/store/toast';
import { Breadcrumbs, Field, PageHeader, Price, Spinner, useTitle } from '@/components/ui';
import { FreeShippingBar, PricesOnRequestNote } from './Cart';
import { ProductPlaceholder } from '@/components/Logo';

type Form = {
  fullName: string;
  phone: string;
  email: string;
  company: string;
  country: string;
  wilaya: string;
  commune: string;
  address: string;
  notes: string;
  paymentMethod: 'cod' | 'bank_transfer';
  saveAddress: boolean;
};

export const LAST_ORDER_KEY = 'hd_last_order';

export default function Checkout() {
  const { t, pick, lang } = useI18n();
  useTitle(t('checkout.title'));
  const { user } = useAuth();
  const cart = useCart();
  const toast = useToast();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [form, setForm] = useState<Form>({
    fullName: '',
    phone: '',
    email: '',
    company: '',
    country: 'DZ',
    wilaya: '',
    commune: '',
    address: '',
    notes: '',
    paymentMethod: 'cod',
    saveAddress: true,
  });
  const [errors, setErrors] = useState<Partial<Record<keyof Form, string>>>({});
  const { quote, isFetching } = useQuote(form.country.length === 2 ? form.country : 'DZ');

  useEffect(() => {
    if (!user) return;
    setForm((f) => ({
      ...f,
      fullName: f.fullName || user.fullName,
      phone: f.phone || user.phone || '',
      email: f.email || user.email,
      company: f.company || user.company || '',
      wilaya: f.wilaya || user.wilaya || '',
      commune: f.commune || user.commune || '',
      address: f.address || user.address || '',
    }));
  }, [user]);

  const set = <K extends keyof Form>(k: K, v: Form[K]) => {
    setForm((f) => ({ ...f, [k]: v }));
    setErrors((e) => ({ ...e, [k]: undefined }));
  };

  const place = useMutation({
    mutationFn: () =>
      api<Order>('/orders', {
        method: 'POST',
        json: {
          items: cart.items.map(({ productId, quantity }) => ({ productId, quantity })),
          customer: { fullName: form.fullName, phone: form.phone, email: form.email, company: form.company || undefined },
          shipping: { country: form.country, wilaya: form.wilaya, commune: form.commune || undefined, address: form.address },
          paymentMethod: form.paymentMethod,
          notes: form.notes || undefined,
          locale: lang,
          saveAddress: !!user && form.saveAddress,
        },
      }),
    onSuccess: (order) => {
      try {
        sessionStorage.setItem(LAST_ORDER_KEY, JSON.stringify(order));
      } catch {
        /* ignore */
      }
      cart.clear();
      qc.invalidateQueries({ queryKey: ['products'] });
      qc.invalidateQueries({ queryKey: ['my-orders'] });
      navigate(`/commande/confirmation/${order.number}`, { replace: true, state: { order } });
    },
    onError: (err) => {
      if (err instanceof ApiError && err.code === 'CART_INVALID') {
        toast({ kind: 'error', message: t('checkout.stockError') });
        qc.invalidateQueries({ queryKey: ['quote'] });
        navigate('/panier');
      } else if (err instanceof ApiError && err.fields) {
        const map: Partial<Record<keyof Form, string>> = {};
        for (const k of Object.keys(err.fields)) map[k.split('.').pop() as keyof Form] = t('checkout.required');
        setErrors(map);
      } else toast({ kind: 'error', message: t('common.error') });
    },
  });

  if (cart.items.length === 0 && !place.isSuccess) return <Navigate to="/panier" replace />;

  const validate = () => {
    const e: Partial<Record<keyof Form, string>> = {};
    if (form.fullName.trim().length < 2) e.fullName = t('checkout.required');
    if (!/^[+0-9 ()-]{9,20}$/.test(form.phone.trim())) e.phone = t('checkout.invalidPhone');
    if (form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) e.email = t('checkout.invalidEmail');
    if (form.country.length !== 2) e.country = t('checkout.required');
    if (form.wilaya.trim().length < 2) e.wilaya = t('checkout.required');
    if (form.address.trim().length < 4) e.address = t('checkout.required');
    setErrors(e);
    return Object.keys(e).length === 0;
  };

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (validate()) place.mutate();
    else document.querySelector('[aria-invalid="true"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  };

  const isDZ = form.country === 'DZ';
  const section = 'card p-6 sm:p-7';
  const h2 = 'mb-5 flex items-center gap-3 text-lg font-bold';
  const step = 'flex size-7 items-center justify-center rounded-full bg-primary-600 font-display text-sm font-bold text-white';

  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('cart.title'), to: '/panier' }, { label: t('checkout.title') }]} />
      <PageHeader title={t('checkout.title')} />
      {!user && (
        <p className="mb-6 rounded-2xl border border-primary-100 bg-primary-50/70 px-5 py-4 text-sm text-navy-800">
          {t('checkout.haveAccount')}{' '}
          <Link to="/connexion?next=/commande" className="font-semibold text-primary-600 hover:underline">
            {t('nav.login')}
          </Link>{' '}
          — {t('checkout.loginFaster')}
        </p>
      )}
      <form onSubmit={submit} noValidate className="grid gap-8 lg:grid-cols-[1fr_400px]">
        <div className="space-y-6">
          <section className={section}>
            <h2 className={h2}>
              <span className={step}>1</span>
              {t('checkout.contact')}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={t('checkout.fullName')} error={errors.fullName}>
                <input className="input" autoComplete="name" value={form.fullName} onChange={(e) => set('fullName', e.target.value)} aria-invalid={!!errors.fullName} />
              </Field>
              <Field label={t('checkout.phone')} error={errors.phone}>
                <input className="input" type="tel" dir="ltr" autoComplete="tel" placeholder="0555 12 34 56" value={form.phone} onChange={(e) => set('phone', e.target.value)} aria-invalid={!!errors.phone} />
              </Field>
              <Field label={t('checkout.email')} error={errors.email}>
                <input className="input" type="email" dir="ltr" autoComplete="email" value={form.email} onChange={(e) => set('email', e.target.value)} aria-invalid={!!errors.email} />
              </Field>
              <Field label={t('checkout.company')}>
                <input className="input" autoComplete="organization" value={form.company} onChange={(e) => set('company', e.target.value)} />
              </Field>
            </div>
          </section>

          <section className={section}>
            <h2 className={h2}>
              <span className={step}>2</span>
              {t('checkout.shipping')}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={t('checkout.country')} error={errors.country}>
                <select
                  className="input"
                  value={isDZ ? 'DZ' : 'OTHER'}
                  onChange={(e) => {
                    set('country', e.target.value === 'DZ' ? 'DZ' : '');
                    set('wilaya', '');
                  }}
                >
                  <option value="DZ">{t('checkout.algeria')}</option>
                  <option value="OTHER">{t('checkout.otherCountry')}</option>
                </select>
              </Field>
              {isDZ ? (
                <Field label={t('checkout.wilaya')} error={errors.wilaya}>
                  <select className="input" value={form.wilaya} onChange={(e) => set('wilaya', e.target.value)} aria-invalid={!!errors.wilaya}>
                    <option value="">{t('checkout.selectWilaya')}</option>
                    {WILAYAS.map((w) => (
                      <option key={w[0]} value={wilayaValue(w)}>
                        {w[0]} - {lang === 'ar' ? w[2] : w[1]}
                      </option>
                    ))}
                  </select>
                </Field>
              ) : (
                <Field label={t('checkout.countryCode')} error={errors.country}>
                  <input className="input uppercase" dir="ltr" maxLength={2} value={form.country} onChange={(e) => set('country', e.target.value.toUpperCase().replace(/[^A-Z]/g, ''))} aria-invalid={!!errors.country} />
                </Field>
              )}
              {!isDZ && (
                <Field label={t('checkout.region')} error={errors.wilaya}>
                  <input className="input" value={form.wilaya} onChange={(e) => set('wilaya', e.target.value)} aria-invalid={!!errors.wilaya} />
                </Field>
              )}
              <Field label={t('checkout.commune')}>
                <input className="input" value={form.commune} onChange={(e) => set('commune', e.target.value)} />
              </Field>
              <Field label={t('checkout.address')} error={errors.address} className="sm:col-span-2">
                <input className="input" autoComplete="street-address" value={form.address} onChange={(e) => set('address', e.target.value)} aria-invalid={!!errors.address} />
              </Field>
              <Field label={t('checkout.notes')} className="sm:col-span-2">
                <textarea className="input" rows={3} value={form.notes} onChange={(e) => set('notes', e.target.value)} />
              </Field>
            </div>
            {user && (
              <label className="mt-4 flex cursor-pointer items-center gap-3 text-sm text-navy-800">
                <input type="checkbox" checked={form.saveAddress} onChange={(e) => set('saveAddress', e.target.checked)} className="size-4 accent-primary-600" />
                {t('checkout.saveAddress')}
              </label>
            )}
          </section>

          <section className={section}>
            <h2 className={h2}>
              <span className={step}>3</span>
              {t('checkout.payment')}
            </h2>
            <div className="grid gap-3 sm:grid-cols-2">
              {(
                [
                  ['cod', t('checkout.cod'), t('checkout.codText'), <Banknote key="i" className="size-6" />],
                  ['bank_transfer', t('checkout.bank'), t('checkout.bankText'), <Building2 key="i" className="size-6" />],
                ] as const
              ).map(([value, title, text, icon]) => (
                <label
                  key={value}
                  className={cx(
                    'flex cursor-pointer gap-4 rounded-2xl border-2 p-4 transition',
                    form.paymentMethod === value ? 'border-primary-500 bg-primary-50/60' : 'border-line hover:border-primary-200',
                  )}
                >
                  <input type="radio" name="payment" value={value} checked={form.paymentMethod === value} onChange={() => set('paymentMethod', value)} className="sr-only" />
                  <span className={cx('flex size-11 shrink-0 items-center justify-center rounded-xl', form.paymentMethod === value ? 'bg-primary-600 text-white' : 'bg-sky-soft text-primary-600')}>{icon}</span>
                  <span>
                    <span className="block font-display font-semibold text-navy-900">{title}</span>
                    <span className="mt-0.5 block text-[13px] text-muted">{text}</span>
                  </span>
                </label>
              ))}
            </div>
          </section>
        </div>

        <aside>
          <div className="card sticky top-[96px] p-6">
            <h2 className="text-lg font-bold">{t('cart.summary')}</h2>
            <ul className="mt-5 max-h-72 space-y-4 overflow-y-auto pe-1">
              {cart.items.map((i) => (
                <li key={i.productId} className="flex items-center gap-3">
                  <span className="relative flex size-14 shrink-0 items-center justify-center rounded-xl bg-sky-soft p-1.5">
                    {i.image ? <img src={i.image} alt="" className="max-h-full max-w-full object-contain mix-blend-multiply" /> : <ProductPlaceholder />}
                    <span className="absolute -end-1.5 -top-1.5 flex size-5 items-center justify-center rounded-full bg-navy-800 text-[10px] font-bold text-white">{i.quantity}</span>
                  </span>
                  <span className="line-clamp-2 flex-1 text-sm text-navy-800">{pick(i.name)}</span>
                  <Price amount={i.price * i.quantity} className="text-sm font-semibold text-navy-900" />
                </li>
              ))}
            </ul>
            <dl className="mt-5 space-y-3 border-t border-line pt-5 text-[15px]">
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
            {isDZ && (
              <div className="mt-5">
                <FreeShippingBar subtotal={quote?.subtotal ?? cart.subtotal} />
                <PricesOnRequestNote />
              </div>
            )}
            <button type="submit" className="btn-primary mt-5 w-full" disabled={place.isPending || !quote}>
              {place.isPending ? (
                <>
                  <Spinner className="size-4 text-white" /> {t('checkout.placing')}
                </>
              ) : (
                t('checkout.placeOrder')
              )}
            </button>
            <p className="mt-4 flex items-center justify-center gap-2 text-center text-xs text-muted">
              <Lock className="size-3.5" /> {t('checkout.secure')}
            </p>
          </div>
        </aside>
      </form>
    </div>
  );
}
