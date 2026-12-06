import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ExternalLink, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { api, ApiError, qs } from '@/lib/api';
import { cx, formatDA } from '@/lib/format';
import type { Brand, Category, Product, ProductList, Spec } from '@/lib/types';
import { useToast } from '@/store/toast';
import { PageLoader, Pagination } from '@/components/ui';
import { AdminPage, btnSm, confirmDelete, ImageUpload, LangTabs, Panel, td, th, Toggle } from './kit';

export function ProductsList() {
  const [params, setParams] = useSearchParams();
  const q = params.get('q') ?? '';
  const status = params.get('status') ?? 'all';
  const category = params.get('category') ?? '';
  const page = Number(params.get('page') ?? 1);
  const [search, setSearch] = useState(q);
  const qc = useQueryClient();
  const toast = useToast();
  const { data: categories } = useQuery({ queryKey: ['admin', 'categories'], queryFn: () => api<Category[]>('/admin/categories') });
  const { data, isLoading } = useQuery({
    queryKey: ['admin', 'products', q, status, category, page],
    queryFn: () => api<ProductList>(`/admin/products${qs({ q, status, category, page, sort: q ? 'popular' : undefined })}`),
    placeholderData: keepPreviousData,
  });
  const set = (patch: Record<string, string>) => {
    const next = new URLSearchParams(params);
    for (const [k, v] of Object.entries(patch)) v ? next.set(k, v) : next.delete(k);
    if (!('page' in patch)) next.delete('page');
    setParams(next);
  };
  const remove = useMutation({
    mutationFn: (id: number) => api(`/admin/products/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['admin'] });
      qc.invalidateQueries({ queryKey: ['products'] });
      toast({ kind: 'success', message: 'Produit supprimé' });
    },
  });
  return (
    <AdminPage
      title="Produits"
      subtitle={data ? `${data.total} produit(s)` : undefined}
      actions={
        <Link to="/admin/produits/nouveau" className="btn-primary !h-11 !px-5 !text-sm">
          <Plus className="size-4" /> Nouveau produit
        </Link>
      }
    >
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <form
          className="relative w-full sm:w-72"
          onSubmit={(e) => {
            e.preventDefault();
            set({ q: search });
          }}
        >
          <Search className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
          <input className="input !h-10 ps-9 !text-sm" placeholder="Nom, référence, marque…" value={search} onChange={(e) => setSearch(e.target.value)} />
        </form>
        <select className="input !h-10 !w-auto !text-sm" value={category} onChange={(e) => set({ category: e.target.value })}>
          <option value="">Toutes les catégories</option>
          {categories?.map((c) => (
            <option key={c.id} value={c.slug}>
              {c.name.fr}
            </option>
          ))}
        </select>
        <select className="input !h-10 !w-auto !text-sm" value={status} onChange={(e) => set({ status: e.target.value })}>
          <option value="all">Tous les statuts</option>
          <option value="active">Actifs</option>
          <option value="inactive">Masqués</option>
        </select>
      </div>
      <Panel className="!p-0">
        {isLoading ? (
          <PageLoader />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line">
                  <th className={th}>Produit</th>
                  <th className={th}>Catégorie</th>
                  <th className={`${th} text-end`}>Prix</th>
                  <th className={`${th} text-end`}>Stock</th>
                  <th className={th}>Statut</th>
                  <th className={th} />
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {data?.items.map((p) => (
                  <tr key={p.id} className="hover:bg-sky-soft/60">
                    <td className={td}>
                      <Link to={`/admin/produits/${p.id}`} className="flex items-center gap-3">
                        <span className="flex size-12 shrink-0 items-center justify-center rounded-lg bg-sky-soft">{p.image && <img src={p.image} alt="" className="max-h-10 max-w-10 object-contain mix-blend-multiply" />}</span>
                        <span>
                          <span className="line-clamp-1 font-medium text-navy-900">{p.name.fr}</span>
                          <span className="text-xs text-muted">
                            {p.sku}
                            {p.brand ? ` · ${p.brand.name}` : ''}
                          </span>
                          {p.posManaged && <span className="ms-2 rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">Géré par le POS</span>}
                        </span>
                      </Link>
                    </td>
                    <td className={`${td} text-navy-800`}>{p.category?.name.fr ?? '—'}</td>
                    <td className={`${td} text-end font-semibold whitespace-nowrap text-navy-900`}>{formatDA(p.price)}</td>
                    <td className={cx(td, 'text-end font-semibold', p.stock === 0 ? 'text-red-500' : p.stock <= 10 ? 'text-amber-600' : 'text-navy-900')}>{p.stock}</td>
                    <td className={td}>
                      <span className={cx('rounded-full px-2 py-0.5 text-xs font-semibold', p.isActive ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500')}>{p.isActive ? 'Actif' : 'Masqué'}</span>
                      {p.isFeatured && <span className="ms-1 rounded-full bg-primary-50 px-2 py-0.5 text-xs font-semibold text-primary-700">Vedette</span>}
                    </td>
                    <td className={`${td} text-end whitespace-nowrap`}>
                      <Link to={`/admin/produits/${p.id}`} className={`${btnSm} text-primary-600 hover:bg-primary-50`} aria-label="Modifier">
                        <Pencil className="size-4" />
                      </Link>
                      <button type="button" className={`${btnSm} text-red-500 hover:bg-red-50`} aria-label="Supprimer" onClick={() => confirmDelete(`« ${p.name.fr} »`) && remove.mutate(p.id)}>
                        <Trash2 className="size-4" />
                      </button>
                    </td>
                  </tr>
                ))}
                {!data?.items.length && (
                  <tr>
                    <td colSpan={6} className="px-4 py-12 text-center text-muted">
                      Aucun produit.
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

type L = { fr: string; ar: string; en: string };
const emptyL = (): L => ({ fr: '', ar: '', en: '' });

interface FormState {
  slug: string;
  sku: string;
  categoryId: string;
  brandId: string;
  name: L;
  short: L;
  description: L;
  specs: Spec[];
  price: string;
  compareAtPrice: string;
  stock: string;
  unit: string;
  imageKey: string | null;
  gallery: string[];
  badge: '' | 'top' | 'new' | 'promo';
  isFeatured: boolean;
  isActive: boolean;
}

const blank: FormState = {
  slug: '',
  sku: '',
  categoryId: '',
  brandId: '',
  name: emptyL(),
  short: emptyL(),
  description: emptyL(),
  specs: [],
  price: '',
  compareAtPrice: '',
  stock: '0',
  unit: '',
  imageKey: null,
  gallery: [],
  badge: '',
  isFeatured: false,
  isActive: true,
};

function fromProduct(p: Product): FormState {
  const gallery = p.images.slice(1).map((u) => u.replace(/^\/api\/media\//, ''));
  return {
    slug: p.slug,
    sku: p.sku,
    categoryId: p.category ? String(p.category.id) : '',
    brandId: p.brand ? String(p.brand.id) : '',
    name: { ...p.name },
    short: { fr: p.short.fr ?? '', ar: p.short.ar ?? '', en: p.short.en ?? '' },
    description: { fr: p.description.fr ?? '', ar: p.description.ar ?? '', en: p.description.en ?? '' },
    specs: p.specs,
    price: String(p.price),
    compareAtPrice: p.compareAtPrice ? String(p.compareAtPrice) : '',
    stock: String(p.stock),
    unit: p.unit ?? '',
    imageKey: p.imageKey,
    gallery,
    badge: p.badge ?? '',
    isFeatured: p.isFeatured,
    isActive: p.isActive,
  };
}

export function ProductForm() {
  const { id } = useParams();
  const isNew = !id;
  const navigate = useNavigate();
  const qc = useQueryClient();
  const toast = useToast();
  const [lang, setLang] = useState<'fr' | 'ar' | 'en'>('fr');
  const [form, setForm] = useState<FormState>(blank);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const { data: categories } = useQuery({ queryKey: ['admin', 'categories'], queryFn: () => api<Category[]>('/admin/categories') });
  const { data: brands } = useQuery({ queryKey: ['admin', 'brands'], queryFn: () => api<Brand[]>('/admin/brands') });
  const { data: product, isLoading } = useQuery({ queryKey: ['admin', 'product', id], queryFn: () => api<Product>(`/admin/products/${id}`), enabled: !isNew });

  useEffect(() => {
    if (product) setForm(fromProduct(product));
  }, [product]);

  const save = useMutation({
    mutationFn: () => {
      const body = {
        slug: form.slug || undefined,
        sku: form.sku,
        categoryId: form.categoryId ? Number(form.categoryId) : null,
        brandId: form.brandId ? Number(form.brandId) : null,
        name: form.name,
        short: form.short,
        description: form.description,
        specs: form.specs.filter((s) => s.label.fr && s.value),
        price: Number(form.price),
        compareAtPrice: form.compareAtPrice ? Number(form.compareAtPrice) : null,
        stock: Number(form.stock),
        unit: form.unit || null,
        imageKey: form.imageKey,
        gallery: form.gallery,
        badge: form.badge || null,
        isFeatured: form.isFeatured,
        isActive: form.isActive,
      };
      return isNew ? api<Product>('/admin/products', { method: 'POST', json: body }) : api<Product>(`/admin/products/${id}`, { method: 'PUT', json: body });
    },
    onSuccess: (p) => {
      qc.invalidateQueries({ queryKey: ['admin'] });
      qc.invalidateQueries({ queryKey: ['products'] });
      qc.invalidateQueries({ queryKey: ['product'] });
      toast({ kind: 'success', message: isNew ? 'Produit créé' : 'Produit enregistré' });
      if (isNew) navigate(`/admin/produits/${p.id}`, { replace: true });
      else setForm(fromProduct(p));
    },
    onError: (err) => {
      if (err instanceof ApiError && err.fields) {
        setErrors(Object.fromEntries(Object.entries(err.fields).map(([k, v]) => [k, String(v)])));
        toast({ kind: 'error', message: 'Veuillez corriger les champs signalés' });
      } else toast({ kind: 'error', message: (err as Error).message });
    },
  });

  if (!isNew && isLoading) return <PageLoader />;

  const set = <K extends keyof FormState>(k: K, v: FormState[K]) => setForm((f) => ({ ...f, [k]: v }));
  const setL = (k: 'name' | 'short' | 'description', v: string) => setForm((f) => ({ ...f, [k]: { ...f[k], [lang]: v } }));
  const err = (k: string) => errors[k] || errors[`${k}.${lang}`];
  const missingLang = (['fr', 'ar', 'en'] as const).filter((l) => !form.name[l]);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    setErrors({});
    if (missingLang.length) {
      setLang(missingLang[0]);
      toast({ kind: 'error', message: 'Le nom est requis dans les 3 langues' });
      return;
    }
    save.mutate();
  };

  return (
    <form onSubmit={submit}>
      <AdminPage
        title={isNew ? 'Nouveau produit' : form.name.fr || 'Produit'}
        actions={
          <>
            <Link to="/admin/produits" className="btn-ghost">
              <ArrowLeft className="size-4" /> Retour
            </Link>
            {!isNew && product?.isActive && (
              <Link to={`/produit/${product.slug}`} target="_blank" className="btn-ghost">
                <ExternalLink className="size-4" /> Voir
              </Link>
            )}
            <button type="submit" className="btn-primary !h-11 !px-6 !text-sm" disabled={save.isPending}>
              Enregistrer
            </button>
          </>
        }
      >
        {product?.posManaged && (
          <div className="mb-6 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
            Ce produit est géré depuis le POS H Dental : nom, prix, stock, catégorie et photos y sont mis à jour.
            Modifiez-le plutôt dans le POS, sinon vos changements ici seront remplacés à la prochaine mise à jour.
          </div>
        )}
        <div className="grid gap-6 xl:grid-cols-[2fr_1fr]">
          <div className="space-y-6">
            <Panel title="Contenu" actions={<LangTabs value={lang} onChange={setLang} />}>
              <div className="space-y-4" dir={lang === 'ar' ? 'rtl' : 'ltr'}>
                <div>
                  <label className="label">Nom ({lang.toUpperCase()}) *</label>
                  <input className="input" value={form.name[lang]} onChange={(e) => setL('name', e.target.value)} aria-invalid={!!err('name')} />
                  {missingLang.length > 0 && <p className="mt-1 text-xs text-amber-600">Manquant : {missingLang.map((l) => l.toUpperCase()).join(', ')}</p>}
                </div>
                <div>
                  <label className="label">Résumé ({lang.toUpperCase()})</label>
                  <textarea className="input" rows={2} value={form.short[lang]} onChange={(e) => setL('short', e.target.value)} />
                </div>
                <div>
                  <label className="label">Description ({lang.toUpperCase()})</label>
                  <textarea className="input" rows={7} value={form.description[lang]} onChange={(e) => setL('description', e.target.value)} />
                </div>
              </div>
            </Panel>

            <Panel
              title="Caractéristiques"
              actions={
                <button type="button" className={`${btnSm} text-primary-600 hover:bg-primary-50`} onClick={() => set('specs', [...form.specs, { label: emptyL(), value: '' }])}>
                  <Plus className="size-4" /> Ajouter
                </button>
              }
            >
              {form.specs.length === 0 && <p className="text-sm text-muted">Aucune caractéristique.</p>}
              <div className="space-y-3">
                {form.specs.map((s, i) => (
                  <div key={i} className="grid gap-2 rounded-xl bg-sky-soft p-3 sm:grid-cols-[1fr_1fr_1fr_1.2fr_auto]">
                    {(['fr', 'ar', 'en'] as const).map((l) => (
                      <input
                        key={l}
                        dir={l === 'ar' ? 'rtl' : 'ltr'}
                        className="input !h-10 !text-sm"
                        placeholder={`Libellé ${l.toUpperCase()}`}
                        value={s.label[l]}
                        onChange={(e) => set('specs', form.specs.map((x, j) => (j === i ? { ...x, label: { ...x.label, [l]: e.target.value } } : x)))}
                      />
                    ))}
                    <input className="input !h-10 !text-sm" placeholder="Valeur" value={s.value} onChange={(e) => set('specs', form.specs.map((x, j) => (j === i ? { ...x, value: e.target.value } : x)))} />
                    <button type="button" className={`${btnSm} justify-center text-red-500 hover:bg-red-50`} onClick={() => set('specs', form.specs.filter((_, j) => j !== i))} aria-label="Retirer">
                      <Trash2 className="size-4" />
                    </button>
                  </div>
                ))}
              </div>
            </Panel>

            <Panel title="Images">
              <p className="mb-3 text-xs text-muted">Image principale puis galerie. Formats : JPG, PNG, WebP (8 Mo max). Les images sont stockées sur Cloudflare R2.</p>
              <div className="grid grid-cols-3 gap-3 sm:grid-cols-5">
                <div>
                  <ImageUpload value={form.imageKey} onChange={(key) => set('imageKey', key)} />
                  <p className="mt-1 text-center text-[11px] font-semibold text-muted">Principale</p>
                </div>
                {form.gallery.map((key, i) => (
                  <ImageUpload key={key + i} value={key} onChange={(k) => set('gallery', k ? form.gallery.map((g, j) => (j === i ? k : g)) : form.gallery.filter((_, j) => j !== i))} />
                ))}
                {form.gallery.length < 12 && <ImageUpload value={null} onChange={(k) => k && set('gallery', [...form.gallery, k])} />}
              </div>
            </Panel>
          </div>

          <div className="space-y-6">
            <Panel title="Publication">
              <div className="space-y-4">
                <Toggle checked={form.isActive} onChange={(v) => set('isActive', v)} label="Visible sur la boutique" />
                <Toggle checked={form.isFeatured} onChange={(v) => set('isFeatured', v)} label="Afficher dans « Les indispensables »" />
                <div>
                  <label className="label">Badge</label>
                  <select className="input !h-11" value={form.badge} onChange={(e) => set('badge', e.target.value as FormState['badge'])}>
                    <option value="">Aucun</option>
                    <option value="top">Top vente</option>
                    <option value="new">Nouveau</option>
                    <option value="promo">Promo</option>
                  </select>
                </div>
              </div>
            </Panel>
            <Panel title="Prix & stock">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="label">Prix (DA) *</label>
                  <input className="input !h-11" inputMode="numeric" required value={form.price} onChange={(e) => set('price', e.target.value.replace(/\D/g, ''))} aria-invalid={!!errors.price} />
                </div>
                <div>
                  <label className="label">Prix barré (DA)</label>
                  <input className="input !h-11" inputMode="numeric" value={form.compareAtPrice} onChange={(e) => set('compareAtPrice', e.target.value.replace(/\D/g, ''))} />
                </div>
                <div>
                  <label className="label">Stock *</label>
                  <input className="input !h-11" inputMode="numeric" required value={form.stock} onChange={(e) => set('stock', e.target.value.replace(/\D/g, ''))} />
                </div>
                <div>
                  <label className="label">Conditionnement</label>
                  <input className="input !h-11" placeholder="boîte de 50" value={form.unit} onChange={(e) => set('unit', e.target.value)} />
                </div>
              </div>
            </Panel>
            <Panel title="Organisation">
              <div className="space-y-3">
                <div>
                  <label className="label">Référence (SKU) *</label>
                  <input className="input !h-11" required value={form.sku} onChange={(e) => set('sku', e.target.value)} aria-invalid={!!errors.sku} />
                  {errors.sku && <p className="mt-1 text-xs text-red-500">{errors.sku}</p>}
                </div>
                <div>
                  <label className="label">Catégorie</label>
                  <select className="input !h-11" value={form.categoryId} onChange={(e) => set('categoryId', e.target.value)}>
                    <option value="">—</option>
                    {categories?.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name.fr}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="label">Marque</label>
                  <select className="input !h-11" value={form.brandId} onChange={(e) => set('brandId', e.target.value)}>
                    <option value="">—</option>
                    {brands?.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="label">Slug (URL)</label>
                  <input className="input !h-11" placeholder="généré automatiquement" value={form.slug} onChange={(e) => set('slug', e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))} aria-invalid={!!errors.slug} />
                  {errors.slug && <p className="mt-1 text-xs text-red-500">{errors.slug}</p>}
                </div>
              </div>
            </Panel>
          </div>
        </div>
      </AdminPage>
    </form>
  );
}
