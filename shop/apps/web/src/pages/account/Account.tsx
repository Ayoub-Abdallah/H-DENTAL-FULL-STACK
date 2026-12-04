import { useEffect, useState, type FormEvent } from 'react';
import { Link, Navigate, NavLink, Outlet, useLocation, useParams } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Heart, LogOut, Package, Shield, User as UserIcon } from 'lucide-react';
import { useI18n } from '@/i18n';
import { api, ApiError, tokenStore } from '@/lib/api';
import { cx, firstName, formatDate } from '@/lib/format';
import type { Order, Product, User } from '@/lib/types';
import { WILAYAS, wilayaValue } from '@/lib/wilayas';
import { useAuth } from '@/store/auth';
import { useToast } from '@/store/toast';
import { useWishlist } from '@/store/wishlist';
import { OrderDetails, StatusBadge } from '@/components/OrderView';
import { ProductCard } from '@/components/ProductCard';
import { PasswordStrength } from '@/components/AuthKit';
import { Breadcrumbs, EmptyState, Field, PageLoader, Price, Spinner, useTitle } from '@/components/ui';

export function RequireAuth({ admin = false, children }: { admin?: boolean; children: React.ReactNode }) {
  const { user, ready } = useAuth();
  const location = useLocation();
  if (!ready) return <PageLoader />;
  if (!user) return <Navigate to={`/connexion?next=${encodeURIComponent(location.pathname)}`} replace />;
  if (admin && user.role !== 'admin') return <Navigate to="/" replace />;
  return <>{children}</>;
}

export function AccountLayout() {
  const { t } = useI18n();
  const { user, logout } = useAuth();
  const links = [
    { to: '/compte', end: true, label: t('account.profile'), icon: UserIcon },
    { to: '/compte/commandes', label: t('account.orders'), icon: Package },
    { to: '/compte/favoris', label: t('account.wishlist'), icon: Heart },
    { to: '/compte/securite', label: t('account.security'), icon: Shield },
  ];
  return (
    <div className="container-x pt-4 pb-20">
      <Breadcrumbs items={[{ label: t('nav.home'), to: '/' }, { label: t('account.title') }]} />
      <h1 className="mb-8 text-[32px] font-extrabold tracking-[-0.02em]">{t('account.hello', { name: firstName(user!.fullName) })}</h1>
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-[250px_1fr] lg:gap-8">
        <aside className="min-w-0">
          <nav className="card no-scrollbar flex gap-1 overflow-x-auto p-2 lg:flex-col">
            {links.map(({ to, end, label, icon: Icon }) => (
              <NavLink key={to} to={to} end={end} className={({ isActive }) => cx('flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold whitespace-nowrap transition', isActive ? 'bg-primary-50 text-primary-600' : 'text-navy-800 hover:bg-sky-soft')}>
                <Icon className="size-[18px]" /> {label}
              </NavLink>
            ))}
            <button type="button" onClick={logout} className="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold whitespace-nowrap text-red-500 transition hover:bg-red-50">
              <LogOut className="size-[18px]" /> {t('nav.logout')}
            </button>
          </nav>
        </aside>
        <div className="min-w-0">
          <Outlet />
        </div>
      </div>
    </div>
  );
}

export function Profile() {
  const { t, lang } = useI18n();
  useTitle(t('account.profile'));
  const { user, setUser } = useAuth();
  const toast = useToast();
  const [form, setForm] = useState({ fullName: '', phone: '', company: '', wilaya: '', commune: '', address: '' });
  useEffect(() => {
    if (user) setForm({ fullName: user.fullName, phone: user.phone ?? '', company: user.company ?? '', wilaya: user.wilaya ?? '', commune: user.commune ?? '', address: user.address ?? '' });
  }, [user]);
  const save = useMutation({
    mutationFn: () => api<User>('/auth/me', { method: 'PATCH', json: form }),
    onSuccess: (u) => {
      setUser(u);
      toast({ kind: 'success', message: t('account.saved') });
    },
    onError: () => toast({ kind: 'error', message: t('common.error') }),
  });
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }));
  return (
    <form
      className="card p-6 sm:p-8"
      onSubmit={(e) => {
        e.preventDefault();
        save.mutate();
      }}
    >
      <h2 className="mb-6 text-xl font-bold">{t('account.profile')}</h2>
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label={t('auth.fullName')}>
          <input className="input" value={form.fullName} onChange={set('fullName')} required minLength={2} />
        </Field>
        <Field label={t('auth.email')}>
          <input className="input bg-sky-soft" dir="ltr" value={user?.email ?? ''} disabled />
        </Field>
        <Field label={t('auth.phone')}>
          <input className="input" dir="ltr" value={form.phone} onChange={set('phone')} />
        </Field>
        <Field label={t('auth.company')}>
          <input className="input" value={form.company} onChange={set('company')} />
        </Field>
      </div>
      <h3 className="mt-8 mb-4 font-display text-base font-bold">{t('account.defaultAddress')}</h3>
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label={t('checkout.wilaya')}>
          <select className="input" value={form.wilaya} onChange={set('wilaya')}>
            <option value="">{t('checkout.selectWilaya')}</option>
            {WILAYAS.map((w) => (
              <option key={w[0]} value={wilayaValue(w)}>
                {w[0]} - {lang === 'ar' ? w[2] : w[1]}
              </option>
            ))}
          </select>
        </Field>
        <Field label={t('checkout.commune')}>
          <input className="input" value={form.commune} onChange={set('commune')} />
        </Field>
        <Field label={t('checkout.address')} className="sm:col-span-2">
          <input className="input" value={form.address} onChange={set('address')} />
        </Field>
      </div>
      <button type="submit" className="btn-primary mt-8" disabled={save.isPending}>
        {save.isPending && <Spinner className="size-4 text-white" />}
        {t('account.save')}
      </button>
    </form>
  );
}

export function MyOrders() {
  const { t, lang } = useI18n();
  useTitle(t('account.orders'));
  const { data, isLoading } = useQuery({ queryKey: ['my-orders'], queryFn: () => api<Order[]>('/me/orders') });
  if (isLoading) return <PageLoader />;
  if (!data?.length) return <EmptyState icon={<Package className="size-7" />} title={t('account.noOrders')} action={<Link to="/produits" className="btn-primary">{t('cart.continue')}</Link>} />;
  return (
    <div className="card overflow-hidden">
      <table className="w-full text-sm">
        <thead className="bg-sky-soft text-start text-xs tracking-wide text-muted uppercase">
          <tr>
            <th className="px-5 py-3 text-start">{t('order.number')}</th>
            <th className="hidden px-5 py-3 text-start sm:table-cell">{t('order.date')}</th>
            <th className="px-5 py-3 text-start">{t('order.status')}</th>
            <th className="px-5 py-3 text-end">{t('order.total')}</th>
            <th className="px-5 py-3" />
          </tr>
        </thead>
        <tbody className="divide-y divide-line">
          {data.map((o) => (
            <tr key={o.id} className="hover:bg-sky-soft/50">
              <td className="px-5 py-4 font-display font-semibold text-navy-900" dir="ltr">
                {o.number}
              </td>
              <td className="hidden px-5 py-4 text-muted sm:table-cell">{formatDate(o.createdAt, lang)}</td>
              <td className="px-5 py-4">
                <StatusBadge status={o.status} />
              </td>
              <td className="px-5 py-4 text-end">
                <Price amount={o.total} className="font-semibold text-navy-900" />
              </td>
              <td className="px-5 py-4 text-end">
                <Link to={`/compte/commandes/${o.number}`} className="font-semibold text-primary-600 hover:underline">
                  {t('account.view')}
                </Link>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

export function MyOrder() {
  const { number = '' } = useParams();
  const { t } = useI18n();
  useTitle(number);
  const { data, isLoading, isError } = useQuery({ queryKey: ['my-order', number], queryFn: () => api<Order>(`/me/orders/${number}`) });
  if (isLoading) return <PageLoader />;
  if (isError || !data) return <EmptyState icon={<Package className="size-7" />} title={t('order.notFound')} />;
  return (
    <div className="card p-6 sm:p-8">
      <div className="mb-6 flex items-center justify-between gap-4">
        <h2 className="text-xl font-bold">{t('order.details')}</h2>
        <StatusBadge status={data.status} />
      </div>
      <OrderDetails order={data} />
    </div>
  );
}

export function MyWishlist() {
  const { t } = useI18n();
  useTitle(t('account.wishlist'));
  const { ids } = useWishlist();
  const { data, isLoading } = useQuery({ queryKey: ['wishlist', [...ids].join(',')], queryFn: () => api<Product[]>('/me/wishlist') });
  if (isLoading) return <PageLoader />;
  const items = (data ?? []).filter((p) => ids.has(p.id));
  if (!items.length) return <EmptyState icon={<Heart className="size-7" />} title={t('account.noWishlist')} action={<Link to="/produits" className="btn-primary">{t('cart.continue')}</Link>} />;
  return (
    <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:gap-5">
      {items.map((p) => (
        <ProductCard key={p.id} product={p} />
      ))}
    </div>
  );
}

export function Security() {
  const { t, lang } = useI18n();
  useTitle(t('account.security'));
  const toast = useToast();
  const [currentPassword, setCurrent] = useState('');
  const [newPassword, setNew] = useState('');
  const [error, setError] = useState('');
  const change = useMutation({
    mutationFn: () => api<{ ok: true; token: string }>('/auth/change-password', { method: 'POST', json: { currentPassword, newPassword, locale: lang } }),
    onSuccess: (res) => {
      // Other sessions are signed out by the server; this one continues with the fresh token.
      tokenStore.set(res.token);
      toast({ kind: 'success', message: t('account.passwordChanged') });
      setCurrent('');
      setNew('');
    },
    onError: (err) => setError(err instanceof ApiError && err.code === 'WRONG_PASSWORD' ? t('account.wrongPassword') : t('common.error')),
  });
  const submit = (e: FormEvent) => {
    e.preventDefault();
    setError('');
    if (newPassword.length < 8) return setError(t('auth.passwordHint'));
    change.mutate();
  };
  return (
    <form onSubmit={submit} className="card max-w-xl p-6 sm:p-8">
      <h2 className="mb-6 text-xl font-bold">{t('account.changePassword')}</h2>
      <div className="space-y-4">
        <Field label={t('account.currentPassword')}>
          <input className="input" dir="ltr" type="password" autoComplete="current-password" value={currentPassword} onChange={(e) => setCurrent(e.target.value)} required />
        </Field>
        <Field label={t('account.newPassword')} hint={t('auth.passwordHint')}>
          <input className="input" dir="ltr" type="password" autoComplete="new-password" value={newPassword} onChange={(e) => setNew(e.target.value)} required />
        </Field>
        <PasswordStrength value={newPassword} />
      </div>
      {error && <p className="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-600">{error}</p>}
      <button type="submit" className="btn-primary mt-6" disabled={change.isPending}>
        {t('account.changePassword')}
      </button>
      <p className="mt-4 text-xs text-muted">{t('auth.otherSessions')}</p>
    </form>
  );
}
