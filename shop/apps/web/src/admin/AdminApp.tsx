import { useState } from 'react';
import { Link, NavLink, Route, Routes, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ExternalLink, LayoutDashboard, LogOut, Mail, Menu, Package, Settings, ShoppingBag, Tags, Users, Award, X } from 'lucide-react';
import { api } from '@/lib/api';
import { cx } from '@/lib/format';
import { useAuth } from '@/store/auth';
import { Logo } from '@/components/Logo';
import { useTitle } from '@/components/ui';
import Dashboard from './Dashboard';
import { OrderDetail, OrdersList } from './Orders';
import { ProductForm, ProductsList } from './Products';
import { BrandsAdmin, CategoriesAdmin } from './Taxonomy';
import { CustomersAdmin, MessagesAdmin, SettingsAdmin } from './Misc';

export default function AdminApp() {
  useTitle('Administration');
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const { data: stats } = useQuery({ queryKey: ['admin', 'stats'], queryFn: () => api<{ totals: { pending: number; unreadMessages: number } }>('/admin/stats'), refetchInterval: 60_000 });
  const links = [
    { to: '/admin', end: true, label: 'Tableau de bord', icon: LayoutDashboard },
    { to: '/admin/commandes', label: 'Commandes', icon: ShoppingBag, count: stats?.totals.pending },
    { to: '/admin/produits', label: 'Produits', icon: Package },
    { to: '/admin/categories', label: 'Catégories', icon: Tags },
    { to: '/admin/marques', label: 'Marques', icon: Award },
    { to: '/admin/clients', label: 'Clients', icon: Users },
    { to: '/admin/messages', label: 'Messages', icon: Mail, count: stats?.totals.unreadMessages },
    { to: '/admin/parametres', label: 'Paramètres', icon: Settings },
  ];
  const nav = (
    <nav className="flex flex-col gap-1">
      {links.map(({ to, end, label, icon: Icon, count }) => (
        <NavLink key={to} to={to} end={end} onClick={() => setOpen(false)} className={({ isActive }) => cx('flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-[14px] font-semibold transition', isActive ? 'bg-primary-600 text-white shadow-[var(--shadow-soft)]' : 'text-navy-800 hover:bg-white')}>
          {({ isActive }) => (
            <>
              <Icon className="size-[18px]" />
              <span className="flex-1">{label}</span>
              {!!count && <span className={cx('rounded-full px-2 py-0.5 text-[11px] font-bold', isActive ? 'bg-white/20 text-white' : 'bg-primary-100 text-primary-700')}>{count}</span>}
            </>
          )}
        </NavLink>
      ))}
    </nav>
  );
  return (
    <div dir="ltr" lang="fr" className="min-h-screen bg-[#f4f7fc] font-sans text-ink">
      <aside className="fixed inset-y-0 start-0 z-30 hidden w-64 flex-col border-e border-line bg-[#eef4fd] p-5 lg:flex">
        <Logo to="/admin" />
        <div className="mt-8 flex-1">{nav}</div>
        <Link to="/" className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-sm font-semibold text-primary-600 hover:bg-white">
          <ExternalLink className="size-4" /> Voir la boutique
        </Link>
      </aside>
      {open && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="absolute inset-0 bg-navy-950/40" onClick={() => setOpen(false)} />
          <div className="absolute inset-y-0 start-0 w-72 bg-[#eef4fd] p-5">
            <div className="mb-8 flex items-center justify-between">
              <Logo to="/admin" />
              <button type="button" onClick={() => setOpen(false)} aria-label="Fermer">
                <X className="size-5" />
              </button>
            </div>
            {nav}
          </div>
        </div>
      )}
      <div className="lg:ps-64">
        <header className="sticky top-0 z-20 flex h-16 items-center gap-4 border-b border-line bg-white/85 px-4 backdrop-blur sm:px-8">
          <button type="button" className="lg:hidden" onClick={() => setOpen(true)} aria-label="Menu">
            <Menu className="size-6" />
          </button>
          <p className="font-display text-sm font-semibold text-muted">Back-office H Dental Products</p>
          <div className="ms-auto flex items-center gap-4">
            <span className="hidden text-sm text-navy-800 sm:inline">{user?.fullName}</span>
            <button
              type="button"
              onClick={() => {
                logout();
                navigate('/');
              }}
              className="flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-red-500 hover:bg-red-50"
            >
              <LogOut className="size-4" /> Déconnexion
            </button>
          </div>
        </header>
        <main className="p-4 sm:p-8">
          <Routes>
            <Route index element={<Dashboard />} />
            <Route path="commandes" element={<OrdersList />} />
            <Route path="commandes/:id" element={<OrderDetail />} />
            <Route path="produits" element={<ProductsList />} />
            <Route path="produits/nouveau" element={<ProductForm />} />
            <Route path="produits/:id" element={<ProductForm />} />
            <Route path="categories" element={<CategoriesAdmin />} />
            <Route path="marques" element={<BrandsAdmin />} />
            <Route path="clients" element={<CustomersAdmin />} />
            <Route path="messages" element={<MessagesAdmin />} />
            <Route path="parametres" element={<SettingsAdmin />} />
          </Routes>
        </main>
      </div>
    </div>
  );
}
