import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Printer, Search } from 'lucide-react';
import { api, qs } from '@/lib/api';
import { cx, formatDA, formatDate } from '@/lib/format';
import { ORDER_STATUSES, type Order, type OrderStatus, type Paginated } from '@/lib/types';
import { useToast } from '@/store/toast';
import { StatusBadge } from '@/components/OrderView';
import { PageLoader, Pagination } from '@/components/ui';
import { AdminPage, Panel, td, th } from './kit';

export const STATUS_FR: Record<OrderStatus, string> = { pending: 'En attente', confirmed: 'Confirmée', processing: 'En préparation', shipped: 'Expédiée', delivered: 'Livrée', cancelled: 'Annulée' };
const METHOD_FR = { cod: 'Paiement à la livraison', bank_transfer: 'Virement / CCP' };

export function OrdersList() {
  const [params, setParams] = useSearchParams();
  const status = params.get('status') ?? '';
  const q = params.get('q') ?? '';
  const page = Number(params.get('page') ?? 1);
  const [search, setSearch] = useState(q);
  const { data, isLoading } = useQuery({
    queryKey: ['admin', 'orders', status, q, page],
    queryFn: () => api<Paginated<Order>>(`/admin/orders${qs({ status, q, page })}`),
    placeholderData: keepPreviousData,
  });
  const set = (patch: Record<string, string>) => {
    const next = new URLSearchParams(params);
    for (const [k, v] of Object.entries(patch)) v ? next.set(k, v) : next.delete(k);
    if (!('page' in patch)) next.delete('page');
    setParams(next);
  };
  return (
    <AdminPage title="Commandes" subtitle={data ? `${data.total} commande(s)` : undefined}>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <div className="flex flex-wrap gap-1 rounded-xl bg-white p-1 shadow-sm">
          {['', ...ORDER_STATUSES].map((s) => (
            <button key={s || 'all'} type="button" onClick={() => set({ status: s })} className={cx('rounded-lg px-3 py-1.5 text-[13px] font-semibold transition', status === s ? 'bg-primary-600 text-white' : 'text-navy-800 hover:bg-sky-soft')}>
              {s ? STATUS_FR[s as OrderStatus] : 'Toutes'}
            </button>
          ))}
        </div>
        <form
          className="relative ms-auto w-full sm:w-72"
          onSubmit={(e) => {
            e.preventDefault();
            set({ q: search });
          }}
        >
          <Search className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
          <input className="input !h-10 ps-9 !text-sm" placeholder="N°, nom, téléphone, e-mail" value={search} onChange={(e) => setSearch(e.target.value)} />
        </form>
      </div>
      <Panel className="!p-0">
        {isLoading ? (
          <PageLoader />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line">
                  <th className={th}>Commande</th>
                  <th className={th}>Client</th>
                  <th className={th}>Livraison</th>
                  <th className={th}>Paiement</th>
                  <th className={th}>Statut</th>
                  <th className={`${th} text-end`}>Total</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {data?.items.map((o) => (
                  <tr key={o.id} className="hover:bg-sky-soft/60">
                    <td className={td}>
                      <Link to={`/admin/commandes/${o.id}`} className="font-semibold text-primary-600 hover:underline">
                        {o.number}
                      </Link>
                      <p className="text-xs text-muted">{formatDate(o.createdAt, 'fr', true)}</p>
                    </td>
                    <td className={td}>
                      <p className="text-navy-900">{o.customer.fullName}</p>
                      <p className="text-xs text-muted">{o.customer.phone}</p>
                    </td>
                    <td className={`${td} text-navy-800`}>{o.shipping.wilaya}</td>
                    <td className={`${td} text-xs text-muted`}>{METHOD_FR[o.paymentMethod]}</td>
                    <td className={td}>
                      <StatusBadge status={o.status} />
                    </td>
                    <td className={`${td} text-end font-semibold whitespace-nowrap text-navy-900`}>{formatDA(o.total)}</td>
                  </tr>
                ))}
                {!data?.items.length && (
                  <tr>
                    <td colSpan={6} className="px-4 py-12 text-center text-muted">
                      Aucune commande.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        )}
      </Panel>
      {data && <Pagination page={page} pages={data.pages} onChange={(p) => set({ page: String(p) })} />}
    </AdminPage>
  );
}

export function OrderDetail() {
  const { id } = useParams();
  const qc = useQueryClient();
  const toast = useToast();
  const { data: o, isLoading } = useQuery({ queryKey: ['admin', 'order', id], queryFn: () => api<Order>(`/admin/orders/${id}`) });
  const [status, setStatus] = useState<OrderStatus | ''>('');
  const [note, setNote] = useState('');
  const [notify, setNotify] = useState(true);
  const update = useMutation({
    mutationFn: () => api<Order>(`/admin/orders/${id}/status`, { method: 'PATCH', json: { status: status || o!.status, note: note || undefined, notify } }),
    onSuccess: (order) => {
      qc.setQueryData(['admin', 'order', id], order);
      qc.invalidateQueries({ queryKey: ['admin'] });
      setNote('');
      setStatus('');
      toast({ kind: 'success', message: 'Commande mise à jour' });
    },
    onError: (e) => toast({ kind: 'error', message: (e as Error).message }),
  });
  if (isLoading || !o) return <PageLoader />;
  return (
    <AdminPage
      title={`Commande ${o.number}`}
      subtitle={formatDate(o.createdAt, 'fr', true)}
      actions={
        <>
          <Link to="/admin/commandes" className="btn-ghost">
            <ArrowLeft className="size-4" /> Retour
          </Link>
          <button type="button" onClick={() => window.print()} className="btn-ghost">
            <Printer className="size-4" /> Imprimer
          </button>
        </>
      }
    >
      <div className="grid gap-6 xl:grid-cols-[2fr_1fr]">
        <div className="space-y-6">
          <Panel title="Articles">
            <ul className="divide-y divide-line">
              {o.items.map((i) => (
                <li key={i.id} className="flex items-center gap-4 py-3">
                  <span className="flex size-12 shrink-0 items-center justify-center rounded-lg bg-sky-soft">{i.image && <img src={i.image} alt="" className="max-h-10 max-w-10 object-contain mix-blend-multiply" />}</span>
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-medium text-navy-900">{i.name}</p>
                    <p className="text-xs text-muted">
                      Réf. {i.sku} · {i.quantity} × {formatDA(i.unitPrice)}
                    </p>
                  </div>
                  <p className="font-semibold text-navy-900">{formatDA(i.lineTotal)}</p>
                </li>
              ))}
            </ul>
            <dl className="ms-auto mt-4 max-w-xs space-y-1.5 border-t border-line pt-4 text-sm">
              <div className="flex justify-between">
                <dt className="text-muted">Sous-total</dt>
                <dd>{formatDA(o.subtotal)}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-muted">Livraison</dt>
                <dd>{o.shippingFee ? formatDA(o.shippingFee) : 'Gratuite'}</dd>
              </div>
              <div className="flex justify-between text-base font-bold text-navy-900">
                <dt>Total</dt>
                <dd>{formatDA(o.total)}</dd>
              </div>
            </dl>
          </Panel>
          <Panel title="Historique">
            <ol className="space-y-4 border-s-2 border-line ps-5">
              {o.events.map((e, i) => (
                <li key={i} className="relative">
                  <span className="absolute -start-[27px] top-1 size-3 rounded-full bg-primary-500 ring-4 ring-white" />
                  <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge status={e.status} />
                    <span className="text-xs text-muted">{formatDate(e.createdAt, 'fr', true)}</span>
                  </div>
                  {e.note && <p className="mt-1 text-sm text-navy-800">{e.note}</p>}
                </li>
              ))}
            </ol>
          </Panel>
        </div>
        <div className="space-y-6">
          <Panel title="Statut">
            <div className="mb-4">
              <StatusBadge status={o.status} />
            </div>
            <label className="label">Nouveau statut</label>
            <select className="input !h-11" value={status || o.status} onChange={(e) => setStatus(e.target.value as OrderStatus)}>
              {ORDER_STATUSES.map((s) => (
                <option key={s} value={s}>
                  {STATUS_FR[s]}
                </option>
              ))}
            </select>
            <label className="label mt-4">Note (facultatif)</label>
            <textarea className="input" rows={3} value={note} onChange={(e) => setNote(e.target.value)} placeholder="Ex. : confirmée par téléphone, colis n°…" />
            {o.customer.email && (
              <label className="mt-3 flex cursor-pointer items-start gap-2.5 text-sm text-navy-800">
                <input type="checkbox" className="mt-0.5 size-4 accent-primary-600" checked={notify} onChange={(e) => setNotify(e.target.checked)} />
                <span>
                  Prévenir le client par e-mail
                  <span className="block text-xs text-muted">{o.customer.email} · la note est incluse dans l'e-mail</span>
                </span>
              </label>
            )}
            <button type="button" className="btn-solid mt-4 h-11 w-full" disabled={update.isPending || ((status || o.status) === o.status && !note)} onClick={() => update.mutate()}>
              Mettre à jour
            </button>
            {(status || o.status) === 'cancelled' && o.status !== 'cancelled' && <p className="mt-3 text-xs text-amber-700">L'annulation remet les quantités en stock.</p>}
          </Panel>
          <Panel title="Client">
            <p className="font-semibold text-navy-900">{o.customer.fullName}</p>
            {o.customer.company && <p className="text-sm text-muted">{o.customer.company}</p>}
            <a href={`tel:${o.customer.phone}`} className="mt-2 block text-sm text-primary-600">
              {o.customer.phone}
            </a>
            {o.customer.email && (
              <a href={`mailto:${o.customer.email}`} className="block text-sm text-primary-600">
                {o.customer.email}
              </a>
            )}
            <p className="mt-2 text-xs text-muted">{o.userId ? 'Client avec compte' : 'Commande invité'}</p>
          </Panel>
          <Panel title="Livraison">
            <p className="text-sm text-navy-900">{o.shipping.address}</p>
            <p className="text-sm text-muted">
              {o.shipping.commune ? `${o.shipping.commune}, ` : ''}
              {o.shipping.wilaya} ({o.shipping.country})
            </p>
            <p className="mt-3 text-sm">
              <span className="text-muted">Paiement : </span>
              <span className="font-semibold text-navy-900">{METHOD_FR[o.paymentMethod]}</span>
            </p>
            {o.notes && <p className="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">{o.notes}</p>}
          </Panel>
        </div>
      </div>
    </AdminPage>
  );
}
