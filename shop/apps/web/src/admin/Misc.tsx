import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Mail, Search, Trash2 } from 'lucide-react';
import { api, qs } from '@/lib/api';
import { cx, formatDA, formatDate } from '@/lib/format';
import type { Paginated } from '@/lib/types';
import { useAuth } from '@/store/auth';
import { useToast } from '@/store/toast';
import { PageLoader, Pagination } from '@/components/ui';
import { AdminPage, btnSm, confirmDelete, Panel, td, th } from './kit';

interface Customer {
  id: number;
  email: string;
  fullName: string;
  phone: string | null;
  company: string | null;
  role: 'customer' | 'admin';
  wilaya: string | null;
  isActive: boolean;
  createdAt: string;
  orderCount: number;
  totalSpent: number;
}

export function CustomersAdmin() {
  const [params, setParams] = useSearchParams();
  const q = params.get('q') ?? '';
  const page = Number(params.get('page') ?? 1);
  const [search, setSearch] = useState(q);
  const { user } = useAuth();
  const qc = useQueryClient();
  const toast = useToast();
  const { data, isLoading } = useQuery({ queryKey: ['admin', 'customers', q, page], queryFn: () => api<Paginated<Customer>>(`/admin/customers${qs({ q, page })}`), placeholderData: keepPreviousData });
  const patch = useMutation({
    mutationFn: ({ id, body }: { id: number; body: Partial<Pick<Customer, 'role' | 'isActive'>> }) => api(`/admin/customers/${id}`, { method: 'PATCH', json: body }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['admin', 'customers'] });
      toast({ kind: 'success', message: 'Compte mis à jour' });
    },
    onError: (e) => toast({ kind: 'error', message: (e as Error).message }),
  });
  return (
    <AdminPage title="Clients" subtitle={data ? `${data.total} compte(s)` : undefined}>
      <form
        className="relative mb-4 w-full sm:w-80"
        onSubmit={(e) => {
          e.preventDefault();
          setParams(search ? { q: search } : {});
        }}
      >
        <Search className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
        <input className="input !h-10 ps-9 !text-sm" placeholder="Nom, e-mail, téléphone, cabinet" value={search} onChange={(e) => setSearch(e.target.value)} />
      </form>
      <Panel className="!p-0">
        {isLoading ? (
          <PageLoader />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line">
                  <th className={th}>Client</th>
                  <th className={th}>Contact</th>
                  <th className={`${th} text-end`}>Commandes</th>
                  <th className={`${th} text-end`}>Total dépensé</th>
                  <th className={th}>Rôle</th>
                  <th className={th}>Accès</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {data?.items.map((c) => (
                  <tr key={c.id} className={cx('hover:bg-sky-soft/60', !c.isActive && 'opacity-60')}>
                    <td className={td}>
                      <p className="font-medium text-navy-900">{c.fullName}</p>
                      <p className="text-xs text-muted">
                        {c.company ?? '—'} · inscrit le {formatDate(c.createdAt, 'fr')}
                      </p>
                    </td>
                    <td className={td}>
                      <p className="text-navy-800">{c.email}</p>
                      <p className="text-xs text-muted">
                        {c.phone ?? ''} {c.wilaya ? `· ${c.wilaya}` : ''}
                      </p>
                    </td>
                    <td className={`${td} text-end`}>{c.orderCount}</td>
                    <td className={`${td} text-end font-semibold whitespace-nowrap`}>{formatDA(c.totalSpent)}</td>
                    <td className={td}>
                      <select className="input !h-9 !w-auto !text-xs" value={c.role} disabled={c.id === user?.id} onChange={(e) => patch.mutate({ id: c.id, body: { role: e.target.value as Customer['role'] } })}>
                        <option value="customer">Client</option>
                        <option value="admin">Administrateur</option>
                      </select>
                    </td>
                    <td className={td}>
                      <button type="button" disabled={c.id === user?.id} className={cx(btnSm, c.isActive ? 'text-red-500 hover:bg-red-50' : 'text-emerald-600 hover:bg-emerald-50', 'disabled:opacity-30')} onClick={() => patch.mutate({ id: c.id, body: { isActive: !c.isActive } })}>
                        {c.isActive ? 'Désactiver' : 'Réactiver'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>
      {data && <Pagination page={page} pages={data.pages} onChange={(p) => setParams({ ...(q ? { q } : {}), page: String(p) })} />}
    </AdminPage>
  );
}

interface Message {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  subject: string | null;
  message: string;
  isRead: boolean;
  createdAt: string;
}

export function MessagesAdmin() {
  const qc = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['admin', 'messages'], queryFn: () => api<Message[]>('/admin/messages') });
  const [openId, setOpenId] = useState<number | null>(null);
  const read = useMutation({ mutationFn: (id: number) => api(`/admin/messages/${id}/read`, { method: 'PATCH' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['admin'] }) });
  const del = useMutation({ mutationFn: (id: number) => api(`/admin/messages/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['admin'] }) });
  if (isLoading) return <PageLoader />;
  return (
    <AdminPage title="Messages" subtitle="Demandes reçues via le formulaire de contact">
      <div className="space-y-3">
        {data?.map((m) => (
          <Panel key={m.id} className={cx(!m.isRead && 'border-primary-200 bg-primary-50/40')}>
            <button
              type="button"
              className="flex w-full items-start gap-4 text-start"
              onClick={() => {
                setOpenId(openId === m.id ? null : m.id);
                if (!m.isRead) read.mutate(m.id);
              }}
            >
              <span className={cx('mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-full', m.isRead ? 'bg-sky-soft text-muted' : 'bg-primary-600 text-white')}>
                <Mail className="size-4" />
              </span>
              <span className="min-w-0 flex-1">
                <span className="flex flex-wrap items-center gap-x-3">
                  <span className={cx('text-navy-900', !m.isRead && 'font-bold')}>{m.name}</span>
                  <span className="text-xs text-muted">{formatDate(m.createdAt, 'fr', true)}</span>
                </span>
                <span className="block text-sm text-navy-800">{m.subject || '(sans sujet)'}</span>
                <span className={cx('mt-1 block text-sm text-muted', openId !== m.id && 'line-clamp-1')}>{m.message}</span>
              </span>
            </button>
            {openId === m.id && (
              <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-line pt-4 text-sm">
                <a className="btn-solid h-9 px-4" href={`mailto:${m.email}?subject=${encodeURIComponent(`Re: ${m.subject ?? 'Votre demande'}`)}`}>
                  Répondre par e-mail
                </a>
                {m.phone && (
                  <a className="font-semibold text-primary-600" href={`tel:${m.phone}`}>
                    {m.phone}
                  </a>
                )}
                <span className="text-muted">{m.email}</span>
                <button type="button" className={`${btnSm} ms-auto text-red-500 hover:bg-red-50`} onClick={() => confirmDelete('ce message') && del.mutate(m.id)}>
                  <Trash2 className="size-4" /> Supprimer
                </button>
              </div>
            )}
          </Panel>
        ))}
        {!data?.length && <Panel>Aucun message.</Panel>}
      </div>
    </AdminPage>
  );
}

const SETTINGS: { key: string; label: string; hint?: string; type?: 'number' | 'textarea' }[] = [
  { key: 'shipping_fee', label: 'Frais de livraison Algérie (DA)', type: 'number' },
  { key: 'free_shipping_threshold', label: 'Livraison gratuite à partir de (DA)', hint: '0 pour désactiver', type: 'number' },
  { key: 'international_shipping_fee', label: 'Frais de livraison international (DA)', type: 'number' },
  { key: 'contact_phone', label: 'Téléphone' },
  { key: 'contact_email', label: 'E-mail' },
  { key: 'notification_email', label: 'E-mail des alertes (nouvelles commandes, messages)', hint: "Vide = l'e-mail de contact ci-dessus" },
  { key: 'contact_address', label: 'Adresse' },
  { key: 'bank_details', label: 'Coordonnées bancaires (affichées après une commande par virement)', type: 'textarea' },
  { key: 'facebook_url', label: 'Facebook (URL)' },
  { key: 'instagram_url', label: 'Instagram (URL)' },
  { key: 'youtube_url', label: 'YouTube (URL)' },
];

export function SettingsAdmin() {
  const qc = useQueryClient();
  const toast = useToast();
  const { data, isLoading } = useQuery({ queryKey: ['admin', 'settings'], queryFn: () => api<Record<string, string>>('/admin/settings') });
  const [form, setForm] = useState<Record<string, string>>({});
  useEffect(() => {
    if (data) setForm(data);
  }, [data]);
  const save = useMutation({
    mutationFn: () => api<Record<string, string>>('/admin/settings', { method: 'PUT', json: Object.fromEntries(SETTINGS.map((s) => [s.key, form[s.key] ?? ''])) }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['settings'] });
      qc.invalidateQueries({ queryKey: ['admin', 'settings'] });
      toast({ kind: 'success', message: 'Paramètres enregistrés' });
    },
  });
  if (isLoading) return <PageLoader />;
  return (
    <AdminPage title="Paramètres" subtitle="Livraison, coordonnées, e-mails et réseaux sociaux">
      <MailPanel />
      <form
        onSubmit={(e) => {
          e.preventDefault();
          save.mutate();
        }}
      >
        <Panel>
          <div className="grid gap-4 md:grid-cols-2">
            {SETTINGS.map((s) => (
              <div key={s.key} className={s.type === 'textarea' ? 'md:col-span-2' : ''}>
                <label className="label">{s.label}</label>
                {s.type === 'textarea' ? (
                  <textarea className="input" rows={3} value={form[s.key] ?? ''} onChange={(e) => setForm({ ...form, [s.key]: e.target.value })} />
                ) : (
                  <input className="input !h-11" inputMode={s.type === 'number' ? 'numeric' : undefined} value={form[s.key] ?? ''} onChange={(e) => setForm({ ...form, [s.key]: s.type === 'number' ? e.target.value.replace(/\D/g, '') : e.target.value })} />
                )}
                {s.hint && <p className="mt-1 text-xs text-muted">{s.hint}</p>}
              </div>
            ))}
          </div>
          <button type="submit" className="btn-primary mt-6 !h-11 !px-6 !text-sm" disabled={save.isPending}>
            Enregistrer
          </button>
        </Panel>
      </form>
    </AdminPage>
  );
}

const PROVIDERS: Record<string, string> = {
  cloudflare: 'Cloudflare Email Service',
  resend: 'Resend',
  brevo: 'Brevo',
  console: 'Mode développement (e-mails affichés dans le terminal)',
};

/** Shows whether transactional e-mails are configured, with a one-click test. */
function MailPanel() {
  const toast = useToast();
  const { data } = useQuery({ queryKey: ['admin', 'mail'], queryFn: () => api<{ provider: string | null; available: boolean }>('/admin/mail/status') });
  const test = useMutation({
    mutationFn: () => api<{ to: string }>('/admin/mail/test', { method: 'POST' }),
    onSuccess: (r) => toast({ kind: 'success', message: `E-mail de test envoyé à ${r.to}` }),
    onError: (e) => toast({ kind: 'error', message: `Échec de l'envoi : ${(e as Error).message}` }),
  });
  if (!data) return null;
  return (
    <Panel className="mb-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-start gap-3">
          <span className={cx('mt-1.5 size-2.5 shrink-0 rounded-full', data.available ? 'bg-emerald-500' : 'bg-amber-500')} />
          <div>
            <p className="font-semibold text-navy-900">{data.available ? 'E-mails activés' : 'E-mails non configurés'}</p>
            <p className="text-sm text-muted">
              {data.available
                ? `Envoi via ${PROVIDERS[data.provider ?? ''] ?? data.provider} : codes de réinitialisation, confirmations de commande, suivi et alertes.`
                : 'Ajoutez MAIL_FROM et un fournisseur (voir DEPLOY.md). Sans cela, « Mot de passe oublié » renvoie vers la page Contact.'}
            </p>
          </div>
        </div>
        {data.available && (
          <button type="button" className="btn-outline !h-10 !px-5 !text-sm" disabled={test.isPending} onClick={() => test.mutate()}>
            Envoyer un e-mail de test
          </button>
        )}
      </div>
    </Panel>
  );
}
