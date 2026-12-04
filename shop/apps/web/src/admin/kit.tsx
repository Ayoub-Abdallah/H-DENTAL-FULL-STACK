import { useRef, useState, type ReactNode } from 'react';
import { ImagePlus, Loader2, X } from 'lucide-react';
import { uploadImage } from '@/lib/api';
import { cx } from '@/lib/format';
import { useToast } from '@/store/toast';

export function AdminPage({ title, subtitle, actions, children }: { title: string; subtitle?: string; actions?: ReactNode; children: ReactNode }) {
  return (
    <div>
      <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-[26px] font-extrabold tracking-[-0.02em]">{title}</h1>
          {subtitle && <p className="mt-1 text-sm text-muted">{subtitle}</p>}
        </div>
        {actions && <div className="flex flex-wrap items-center gap-3">{actions}</div>}
      </div>
      {children}
    </div>
  );
}

export function Panel({ title, actions, children, className }: { title?: string; actions?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section className={cx('rounded-2xl border border-line bg-white p-5 shadow-[0_6px_20px_-14px_rgba(20,70,160,0.25)]', className)}>
      {(title || actions) && (
        <div className="mb-4 flex items-center justify-between gap-3">
          {title && <h2 className="font-display text-[15px] font-bold text-navy-900">{title}</h2>}
          {actions}
        </div>
      )}
      {children}
    </section>
  );
}

export const th = 'px-4 py-3 text-start text-[11.5px] font-semibold tracking-wide text-muted uppercase';
export const td = 'px-4 py-3 align-middle';
export const btnSm = 'inline-flex h-9 items-center gap-2 rounded-lg px-3 text-[13px] font-semibold transition';

export function Toggle({ checked, onChange, label }: { checked: boolean; onChange: (v: boolean) => void; label?: string }) {
  return (
    <label className="inline-flex cursor-pointer items-center gap-3 text-sm text-navy-800">
      <button type="button" role="switch" aria-checked={checked} onClick={() => onChange(!checked)} className={cx('relative h-6 w-11 rounded-full transition', checked ? 'bg-primary-600' : 'bg-line-strong')}>
        <span className={cx('absolute top-0.5 size-5 rounded-full bg-white shadow transition-all', checked ? 'start-[22px]' : 'start-0.5')} />
      </button>
      {label}
    </label>
  );
}

export function ImageUpload({ value, url, onChange, folder = 'products', className }: { value: string | null; url?: string | null; onChange: (key: string | null, url: string | null) => void; folder?: string; className?: string }) {
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const toast = useToast();
  const src = url ?? (value ? (/^(https?:)?\//.test(value) ? value : `/api/media/${value}`) : null);
  const pick = async (file?: File) => {
    if (!file) return;
    setBusy(true);
    try {
      const res = await uploadImage(file, folder);
      onChange(res.key, res.url);
    } catch (err) {
      toast({ kind: 'error', message: (err as Error).message || 'Upload failed' });
    } finally {
      setBusy(false);
      if (input.current) input.current.value = '';
    }
  };
  return (
    <div className={cx('relative flex aspect-square items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-line-strong bg-sky-soft', className)}>
      {src ? (
        <>
          <img src={src} alt="" className="max-h-full max-w-full object-contain p-2 mix-blend-multiply" />
          <button type="button" onClick={() => onChange(null, null)} className="absolute end-1.5 top-1.5 flex size-7 items-center justify-center rounded-full bg-white text-red-500 shadow" aria-label="Retirer">
            <X className="size-4" />
          </button>
        </>
      ) : (
        <button type="button" onClick={() => input.current?.click()} className="flex h-full w-full flex-col items-center justify-center gap-2 text-xs font-semibold text-muted hover:text-primary-600" disabled={busy}>
          {busy ? <Loader2 className="size-6 animate-spin" /> : <ImagePlus className="size-6" />}
          {busy ? 'Envoi…' : 'Ajouter une image'}
        </button>
      )}
      <input ref={input} type="file" accept="image/png,image/jpeg,image/webp,image/avif,image/gif,image/svg+xml" className="hidden" onChange={(e) => pick(e.target.files?.[0])} />
    </div>
  );
}

export function Modal({ title, onClose, children, wide }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-navy-950/40 p-4 backdrop-blur-sm sm:items-center" role="dialog" aria-modal="true" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={cx('w-full rounded-2xl bg-white p-6 shadow-2xl', wide ? 'max-w-3xl' : 'max-w-lg')}>
        <div className="mb-5 flex items-center justify-between">
          <h2 className="text-lg font-bold">{title}</h2>
          <button type="button" onClick={onClose} className="flex size-9 items-center justify-center rounded-full hover:bg-sky-soft" aria-label="Fermer">
            <X className="size-5" />
          </button>
        </div>
        {children}
      </div>
    </div>
  );
}

export function LangTabs({ value, onChange }: { value: 'fr' | 'ar' | 'en'; onChange: (v: 'fr' | 'ar' | 'en') => void }) {
  return (
    <div className="inline-flex rounded-xl bg-sky-soft p-1">
      {(['fr', 'ar', 'en'] as const).map((l) => (
        <button key={l} type="button" onClick={() => onChange(l)} className={cx('rounded-lg px-4 py-1.5 font-display text-xs font-bold transition', value === l ? 'bg-white text-primary-600 shadow' : 'text-muted')}>
          {l === 'fr' ? 'Français' : l === 'ar' ? 'العربية' : 'English'}
        </button>
      ))}
    </div>
  );
}

export function confirmDelete(what: string) {
  return window.confirm(`Supprimer ${what} ? Cette action est irréversible.`);
}
