import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { cx } from '@/lib/format';
import type { Brand, Category } from '@/lib/types';
import { useToast } from '@/store/toast';
import { BrandWordmark } from '@/components/BrandWordmark';
import { PageLoader } from '@/components/ui';
import { AdminPage, btnSm, confirmDelete, ImageUpload, Modal, Panel, td, th, Toggle } from './kit';

function useSaver<T>(path: string, keys: string[][], onDone: () => void) {
  const qc = useQueryClient();
  const toast = useToast();
  return useMutation({
    mutationFn: ({ id, body }: { id?: number; body: unknown }) => api<T>(id ? `${path}/${id}` : path, { method: id ? 'PUT' : 'POST', json: body }),
    onSuccess: () => {
      keys.forEach((k) => qc.invalidateQueries({ queryKey: k }));
      toast({ kind: 'success', message: 'Enregistré' });
      onDone();
    },
    onError: (e) => toast({ kind: 'error', message: e instanceof ApiError && e.code === 'DUPLICATE' ? 'Ce slug est déjà utilisé' : (e as Error).message }),
  });
}

function useDeleter(path: string, keys: string[][]) {
  const qc = useQueryClient();
  const toast = useToast();
  return useMutation({
    mutationFn: (id: number) => api(`${path}/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      keys.forEach((k) => qc.invalidateQueries({ queryKey: k }));
      toast({ kind: 'success', message: 'Supprimé' });
    },
  });
}

type CatForm = { id?: number; slug: string; name: { fr: string; ar: string; en: string }; description: { fr: string; ar: string; en: string }; imageKey: string | null; sortOrder: number; isActive: boolean };

export function CategoriesAdmin() {
  const { data, isLoading } = useQuery({ queryKey: ['admin', 'categories'], queryFn: () => api<Category[]>('/admin/categories') });
  const [editing, setEditing] = useState<CatForm | null>(null);
  const keys = [['admin'], ['categories']];
  const save = useSaver<Category>('/admin/categories', keys, () => setEditing(null));
  const del = useDeleter('/admin/categories', keys);
  const open = (c?: Category) =>
    setEditing(
      c
        ? { id: c.id, slug: c.slug, name: { ...c.name }, description: { fr: c.description.fr ?? '', ar: c.description.ar ?? '', en: c.description.en ?? '' }, imageKey: c.imageKey, sortOrder: c.sortOrder, isActive: c.isActive }
        : { slug: '', name: { fr: '', ar: '', en: '' }, description: { fr: '', ar: '', en: '' }, imageKey: null, sortOrder: (data?.length ?? 0) + 1, isActive: true },
    );
  return (
    <AdminPage
      title="Catégories"
      subtitle="L'ordre détermine l'affichage sur la page d'accueil"
      actions={
        <button type="button" className="btn-primary !h-11 !px-5 !text-sm" onClick={() => open()}>
          <Plus className="size-4" /> Nouvelle catégorie
        </button>
      }
    >
      <Panel className="!p-0">
        {isLoading ? (
          <PageLoader />
        ) : (
          <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-line">
                <th className={th}>Catégorie</th>
                <th className={th}>Arabe / Anglais</th>
                <th className={`${th} text-end`}>Produits</th>
                <th className={`${th} text-end`}>Ordre</th>
                <th className={th} />
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {data?.map((c) => (
                <tr key={c.id} className={cx('hover:bg-sky-soft/60', !c.isActive && 'opacity-50')}>
                  <td className={td}>
                    <div className="flex items-center gap-3">
                      <span className="flex size-12 items-center justify-center rounded-lg bg-sky-soft">{c.image && <img src={c.image} alt="" className="max-h-10 max-w-10 object-contain mix-blend-multiply" />}</span>
                      <span>
                        <span className="block font-medium text-navy-900">{c.name.fr}</span>
                        <span className="text-xs text-muted">/{c.slug}</span>
                      </span>
                    </div>
                  </td>
                  <td className={`${td} text-muted`}>
                    <span dir="rtl">{c.name.ar}</span> · {c.name.en}
                  </td>
                  <td className={`${td} text-end`}>{c.productCount}</td>
                  <td className={`${td} text-end`}>{c.sortOrder}</td>
                  <td className={`${td} text-end whitespace-nowrap`}>
                    <button type="button" className={`${btnSm} text-primary-600 hover:bg-primary-50`} onClick={() => open(c)} aria-label="Modifier">
                      <Pencil className="size-4" />
                    </button>
                    <button type="button" className={`${btnSm} text-red-500 hover:bg-red-50`} onClick={() => confirmDelete(`la catégorie « ${c.name.fr} » (les produits seront conservés sans catégorie)`) && del.mutate(c.id)} aria-label="Supprimer">
                      <Trash2 className="size-4" />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
        )}
      </Panel>
      {editing && (
        <Modal title={editing.id ? 'Modifier la catégorie' : 'Nouvelle catégorie'} onClose={() => setEditing(null)} wide>
          <form
            className="grid gap-4 sm:grid-cols-[180px_1fr]"
            onSubmit={(e) => {
              e.preventDefault();
              const { id, ...body } = editing;
              save.mutate({ id, body: { ...body, slug: body.slug || undefined } });
            }}
          >
            <div>
              <ImageUpload value={editing.imageKey} folder="categories" onChange={(k) => setEditing({ ...editing, imageKey: k })} />
            </div>
            <div className="grid gap-3">
              {(['fr', 'ar', 'en'] as const).map((l) => (
                <div key={l}>
                  <label className="label">Nom ({l.toUpperCase()}) *</label>
                  <input className="input !h-11" dir={l === 'ar' ? 'rtl' : 'ltr'} required value={editing.name[l]} onChange={(e) => setEditing({ ...editing, name: { ...editing.name, [l]: e.target.value } })} />
                </div>
              ))}
            </div>
            <div className="grid gap-3 sm:col-span-2 sm:grid-cols-3">
              {(['fr', 'ar', 'en'] as const).map((l) => (
                <div key={l}>
                  <label className="label">Description ({l.toUpperCase()})</label>
                  <textarea className="input" rows={3} dir={l === 'ar' ? 'rtl' : 'ltr'} value={editing.description[l]} onChange={(e) => setEditing({ ...editing, description: { ...editing.description, [l]: e.target.value } })} />
                </div>
              ))}
            </div>
            <div className="grid gap-3 sm:col-span-2 sm:grid-cols-3 sm:items-end">
              <div>
                <label className="label">Slug</label>
                <input className="input !h-11" placeholder="automatique" value={editing.slug} onChange={(e) => setEditing({ ...editing, slug: e.target.value })} />
              </div>
              <div>
                <label className="label">Ordre</label>
                <input className="input !h-11" type="number" value={editing.sortOrder} onChange={(e) => setEditing({ ...editing, sortOrder: Number(e.target.value) })} />
              </div>
              <div className="pb-3">
                <Toggle checked={editing.isActive} onChange={(v) => setEditing({ ...editing, isActive: v })} label="Visible" />
              </div>
            </div>
            <div className="flex justify-end gap-3 sm:col-span-2">
              <button type="button" className="btn-ghost" onClick={() => setEditing(null)}>
                Annuler
              </button>
              <button type="submit" className="btn-primary !h-11 !px-6 !text-sm" disabled={save.isPending}>
                Enregistrer
              </button>
            </div>
          </form>
        </Modal>
      )}
    </AdminPage>
  );
}

type BrandForm = { id?: number; slug: string; name: string; logoKey: string | null; country: string; website: string; sortOrder: number; isActive: boolean };

export function BrandsAdmin() {
  const { data, isLoading } = useQuery({ queryKey: ['admin', 'brands'], queryFn: () => api<Brand[]>('/admin/brands') });
  const [editing, setEditing] = useState<BrandForm | null>(null);
  const keys = [['admin'], ['brands']];
  const save = useSaver<Brand>('/admin/brands', keys, () => setEditing(null));
  const del = useDeleter('/admin/brands', keys);
  const open = (b?: Brand) =>
    setEditing(
      b
        ? { id: b.id, slug: b.slug, name: b.name, logoKey: b.logoKey, country: b.country ?? '', website: b.website ?? '', sortOrder: b.sortOrder, isActive: b.isActive }
        : { slug: '', name: '', logoKey: null, country: '', website: '', sortOrder: (data?.length ?? 0) + 1, isActive: true },
    );
  return (
    <AdminPage
      title="Marques"
      subtitle="Les 6 premières (par ordre) apparaissent sur la page d'accueil"
      actions={
        <button type="button" className="btn-primary !h-11 !px-5 !text-sm" onClick={() => open()}>
          <Plus className="size-4" /> Nouvelle marque
        </button>
      }
    >
      <Panel className="!p-0">
        {isLoading ? (
          <PageLoader />
        ) : (
          <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-line">
                <th className={th}>Marque</th>
                <th className={th}>Pays</th>
                <th className={`${th} text-end`}>Produits</th>
                <th className={`${th} text-end`}>Ordre</th>
                <th className={th} />
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {data?.map((b) => (
                <tr key={b.id} className={cx('hover:bg-sky-soft/60', !b.isActive && 'opacity-50')}>
                  <td className={td}>
                    <div className="flex items-center gap-4">
                      <span className="flex h-10 w-28 items-center justify-center">{b.logo ? <img src={b.logo} alt="" className="max-h-8 max-w-24 object-contain" /> : <BrandWordmark slug={b.slug} name={b.name} className="scale-75" />}</span>
                      <span className="font-medium text-navy-900">{b.name}</span>
                    </div>
                  </td>
                  <td className={`${td} text-muted`}>{b.country}</td>
                  <td className={`${td} text-end`}>{b.productCount}</td>
                  <td className={`${td} text-end`}>{b.sortOrder}</td>
                  <td className={`${td} text-end whitespace-nowrap`}>
                    <button type="button" className={`${btnSm} text-primary-600 hover:bg-primary-50`} onClick={() => open(b)} aria-label="Modifier">
                      <Pencil className="size-4" />
                    </button>
                    <button type="button" className={`${btnSm} text-red-500 hover:bg-red-50`} onClick={() => confirmDelete(`la marque « ${b.name} »`) && del.mutate(b.id)} aria-label="Supprimer">
                      <Trash2 className="size-4" />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
        )}
      </Panel>
      {editing && (
        <Modal title={editing.id ? 'Modifier la marque' : 'Nouvelle marque'} onClose={() => setEditing(null)}>
          <form
            className="grid gap-4 sm:grid-cols-[130px_1fr]"
            onSubmit={(e) => {
              e.preventDefault();
              const { id, ...body } = editing;
              save.mutate({ id, body: { ...body, slug: body.slug || undefined, country: body.country || null, website: body.website || null } });
            }}
          >
            <div>
              <ImageUpload value={editing.logoKey} folder="brands" onChange={(k) => setEditing({ ...editing, logoKey: k })} />
              <p className="mt-1 text-center text-[11px] text-muted">Logo (facultatif)</p>
            </div>
            <div className="grid gap-3">
              <div>
                <label className="label">Nom *</label>
                <input className="input !h-11" required value={editing.name} onChange={(e) => setEditing({ ...editing, name: e.target.value })} />
              </div>
              <div>
                <label className="label">Pays</label>
                <input className="input !h-11" value={editing.country} onChange={(e) => setEditing({ ...editing, country: e.target.value })} />
              </div>
              <div>
                <label className="label">Site web</label>
                <input className="input !h-11" type="url" value={editing.website} onChange={(e) => setEditing({ ...editing, website: e.target.value })} />
              </div>
            </div>
            <div className="grid gap-3 sm:col-span-2 sm:grid-cols-3 sm:items-end">
              <div>
                <label className="label">Slug</label>
                <input className="input !h-11" placeholder="automatique" value={editing.slug} onChange={(e) => setEditing({ ...editing, slug: e.target.value })} />
              </div>
              <div>
                <label className="label">Ordre</label>
                <input className="input !h-11" type="number" value={editing.sortOrder} onChange={(e) => setEditing({ ...editing, sortOrder: Number(e.target.value) })} />
              </div>
              <div className="pb-3">
                <Toggle checked={editing.isActive} onChange={(v) => setEditing({ ...editing, isActive: v })} label="Visible" />
              </div>
            </div>
            <div className="flex justify-end gap-3 sm:col-span-2">
              <button type="button" className="btn-ghost" onClick={() => setEditing(null)}>
                Annuler
              </button>
              <button type="submit" className="btn-primary !h-11 !px-6 !text-sm" disabled={save.isPending}>
                Enregistrer
              </button>
            </div>
          </form>
        </Modal>
      )}
    </AdminPage>
  );
}
