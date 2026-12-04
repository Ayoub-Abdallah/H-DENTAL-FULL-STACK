import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, Banknote, Clock, Package, ShoppingBag, Users } from 'lucide-react';
import { api } from '@/lib/api';
import { formatDA, formatDate } from '@/lib/format';
import type { Order, OrderStatus } from '@/lib/types';
import { ORDER_STATUSES } from '@/lib/types';
import { StatusBadge } from '@/components/OrderView';
import { PageLoader } from '@/components/ui';
import { AdminPage, Panel, td, th } from './kit';

interface Stats {
  totals: { revenue: number; orders: number; pending: number; customers: number; products: number; unreadMessages: number; revenue30d: number; orders30d: number };
  byStatus: Partial<Record<OrderStatus, number>>;
  series: { day: string; orders: number; revenue: number }[];
  topProducts: { productId: number; name: string; image: string | null; quantity: number; revenue: number }[];
  lowStock: { id: number; sku: string; name: string; stock: number; image: string | null }[];
  recentOrders: Order[];
}

const STATUS_FR: Record<OrderStatus, string> = { pending: 'En attente', confirmed: 'Confirmée', processing: 'En préparation', shipped: 'Expédiée', delivered: 'Livrée', cancelled: 'Annulée' };

function Kpi({ icon: Icon, label, value, hint }: { icon: typeof Banknote; label: string; value: string; hint?: string }) {
  return (
    <Panel>
      <div className="flex items-start justify-between">
        <div>
          <p className="text-[13px] font-medium text-muted">{label}</p>
          <p className="mt-2 font-display text-[26px] leading-none font-extrabold text-navy-900">{value}</p>
          {hint && <p className="mt-2 text-xs text-muted">{hint}</p>}
        </div>
        <span className="flex size-11 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
          <Icon className="size-5" />
        </span>
      </div>
    </Panel>
  );
}

/** Single-series daily revenue: one hue, thin rounded bars, recessive axis, hover tooltip. */
function RevenueChart({ series }: { series: Stats['series'] }) {
  const [hover, setHover] = useState<number | null>(null);
  const max = Math.max(...series.map((s) => s.revenue), 1);
  const W = 720;
  const H = 200;
  const pad = { l: 8, r: 8, t: 12, b: 24 };
  const bw = (W - pad.l - pad.r) / series.length;
  const y = (v: number) => pad.t + (H - pad.t - pad.b) * (1 - v / max);
  const h = hover !== null ? series[hover] : null;
  return (
    <div className="relative">
      <svg viewBox={`0 0 ${W} ${H}`} className="h-[220px] w-full" onMouseLeave={() => setHover(null)} role="img" aria-label="Chiffre d'affaires des 30 derniers jours">
        {[0.25, 0.5, 0.75, 1].map((f) => (
          <line key={f} x1={pad.l} x2={W - pad.r} y1={y(max * f)} y2={y(max * f)} stroke="#deeef6" strokeWidth="1" />
        ))}
        <line x1={pad.l} x2={W - pad.r} y1={H - pad.b} y2={H - pad.b} stroke="#cfebf6" strokeWidth="1" />
        {series.map((s, i) => {
          const x = pad.l + i * bw + 2;
          const top = y(s.revenue);
          const height = Math.max(H - pad.b - top, s.revenue > 0 ? 2 : 0);
          return (
            <g key={s.day} onMouseEnter={() => setHover(i)}>
              <rect x={pad.l + i * bw} y={pad.t} width={bw} height={H - pad.t - pad.b} fill="transparent" />
              {height > 0 && <path d={`M${x} ${H - pad.b} V${top + 4} q0 -4 4 -4 h${bw - 12} q4 0 4 4 V${H - pad.b} Z`} fill={hover === i ? '#0b5f86' : '#0f96c7'} />}
            </g>
          );
        })}
        {[0, 9, 19, 29].map((i) =>
          series[i] ? (
            <text key={i} x={pad.l + i * bw + bw / 2} y={H - 6} textAnchor="middle" fontSize="11" fill="#6c82ad">
              {series[i].day.slice(8, 10)}/{series[i].day.slice(5, 7)}
            </text>
          ) : null,
        )}
      </svg>
      {h && (
        <div className="pointer-events-none absolute top-0 rounded-xl border border-line bg-white px-3 py-2 text-xs shadow-lg" style={{ left: `clamp(0px, calc(${((hover! + 0.5) / series.length) * 100}% - 70px), calc(100% - 150px))` }}>
          <p className="font-semibold text-navy-900">{formatDate(h.day, 'fr')}</p>
          <p className="text-ink">{formatDA(h.revenue)}</p>
          <p className="text-muted">{h.orders} commande(s)</p>
        </div>
      )}
    </div>
  );
}

export default function Dashboard() {
  const { data, isLoading } = useQuery({ queryKey: ['admin', 'stats'], queryFn: () => api<Stats>('/admin/stats') });
  if (isLoading || !data) return <PageLoader />;
  const { totals } = data;
  return (
    <AdminPage title="Tableau de bord" subtitle="Vue d'ensemble de l'activité de la boutique">
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Kpi icon={Banknote} label="Chiffre d'affaires (30 j)" value={formatDA(totals.revenue30d)} hint={`Total : ${formatDA(totals.revenue)}`} />
        <Kpi icon={ShoppingBag} label="Commandes (30 j)" value={String(totals.orders30d)} hint={`Total : ${totals.orders}`} />
        <Kpi icon={Clock} label="À traiter" value={String(totals.pending)} hint="Commandes en attente" />
        <Kpi icon={Users} label="Clients" value={String(totals.customers)} hint={`${totals.products} produits actifs`} />
      </div>

      <div className="mt-6 grid grid-cols-1 gap-6 [&>*]:min-w-0 xl:grid-cols-[2fr_1fr]">
        <Panel title="Chiffre d'affaires — 30 derniers jours">
          <RevenueChart series={data.series} />
        </Panel>
        <Panel title="Commandes par statut">
          <ul className="space-y-3">
            {ORDER_STATUSES.map((s) => {
              const n = data.byStatus[s] ?? 0;
              const pct = totals.orders ? (n / totals.orders) * 100 : 0;
              return (
                <li key={s}>
                  <Link to={`/admin/commandes?status=${s}`} className="block">
                    <div className="flex justify-between text-sm">
                      <span className="text-navy-800">{STATUS_FR[s]}</span>
                      <span className="font-semibold text-navy-900">{n}</span>
                    </div>
                    <div className="mt-1.5 h-1.5 rounded-full bg-sky-soft">
                      <div className="h-full rounded-full bg-primary-500" style={{ width: `${pct}%` }} />
                    </div>
                  </Link>
                </li>
              );
            })}
          </ul>
        </Panel>
      </div>

      <div className="mt-6 grid grid-cols-1 gap-6 [&>*]:min-w-0 xl:grid-cols-[2fr_1fr]">
        <Panel title="Dernières commandes" actions={<Link to="/admin/commandes" className="text-sm font-semibold text-primary-600">Tout voir</Link>} className="!p-0 [&>div]:px-5 [&>div]:pt-5">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line">
                  <th className={th}>N°</th>
                  <th className={th}>Client</th>
                  <th className={th}>Statut</th>
                  <th className={`${th} text-end`}>Total</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {data.recentOrders.map((o) => (
                  <tr key={o.id} className="hover:bg-sky-soft/60">
                    <td className={td}>
                      <Link to={`/admin/commandes/${o.id}`} className="font-semibold whitespace-nowrap text-primary-600 hover:underline">
                        {o.number}
                      </Link>
                      <p className="text-xs text-muted">{formatDate(o.createdAt, 'fr', true)}</p>
                    </td>
                    <td className={td}>
                      <p className="text-navy-900">{o.customer.fullName}</p>
                      <p className="text-xs text-muted">{o.shipping.wilaya}</p>
                    </td>
                    <td className={td}>
                      <StatusBadge status={o.status} />
                    </td>
                    <td className={`${td} text-end font-semibold whitespace-nowrap text-navy-900`}>{formatDA(o.total)}</td>
                  </tr>
                ))}
                {!data.recentOrders.length && (
                  <tr>
                    <td colSpan={4} className="px-4 py-10 text-center text-muted">
                      Aucune commande pour le moment.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </Panel>
        <div className="space-y-6">
          <Panel title="Stock faible">
            <ul className="space-y-3">
              {data.lowStock.map((p) => (
                <li key={p.id}>
                  <Link to={`/admin/produits/${p.id}`} className="flex items-center gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-sky-soft">{p.image && <img src={p.image} alt="" className="max-h-8 max-w-8 object-contain mix-blend-multiply" />}</span>
                    <span className="line-clamp-1 flex-1 text-sm text-navy-800">{p.name}</span>
                    <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${p.stock === 0 ? 'bg-red-50 text-red-600' : 'bg-amber-50 text-amber-700'}`}>
                      <AlertTriangle className="size-3" /> {p.stock}
                    </span>
                  </Link>
                </li>
              ))}
              {!data.lowStock.length && <p className="text-sm text-muted">Tous les stocks sont suffisants.</p>}
            </ul>
          </Panel>
          <Panel title="Meilleures ventes">
            <ul className="space-y-3">
              {data.topProducts.map((p) => (
                <li key={p.productId} className="flex items-center gap-3">
                  <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-sky-soft">{p.image ? <img src={p.image} alt="" className="max-h-8 max-w-8 object-contain mix-blend-multiply" /> : <Package className="size-4 text-muted" />}</span>
                  <span className="line-clamp-1 flex-1 text-sm text-navy-800">{p.name}</span>
                  <span className="text-xs font-semibold text-navy-900">×{p.quantity}</span>
                </li>
              ))}
              {!data.topProducts.length && <p className="text-sm text-muted">Pas encore de ventes.</p>}
            </ul>
          </Panel>
        </div>
      </div>
    </AdminPage>
  );
}
