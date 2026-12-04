import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import fr, { type Dict } from './fr';
import en from './en';
import ar from './ar';

export type Lang = 'fr' | 'ar' | 'en';
export const LANGS: Lang[] = ['fr', 'ar', 'en'];
const DICTS: Record<Lang, Dict> = { fr, ar, en };
const STORAGE_KEY = 'hd_lang';

type Path<T, P extends string = ''> = {
  [K in keyof T & string]: T[K] extends string ? `${P}${K}` : Path<T[K], `${P}${K}.`>;
}[keyof T & string];
export type TKey = Path<Dict>;

export type L10n = { fr: string; ar: string; en: string };

interface I18nValue {
  lang: Lang;
  dir: 'ltr' | 'rtl';
  setLang: (l: Lang) => void;
  t: (key: TKey, vars?: Record<string, string | number>) => string;
  /** Picks the current language from a { fr, ar, en } field, falling back to French. */
  pick: (v: L10n | null | undefined) => string;
}

const I18nContext = createContext<I18nValue | null>(null);

function initialLang(): Lang {
  try {
    const fromUrl = new URLSearchParams(location.search).get('lang');
    if (LANGS.includes(fromUrl as Lang)) return fromUrl as Lang;
    const saved = localStorage.getItem(STORAGE_KEY);
    if (LANGS.includes(saved as Lang)) return saved as Lang;
  } catch {
    /* storage unavailable */
  }
  return 'fr';
}

export function I18nProvider({ children }: { children: ReactNode }) {
  const [lang, setLangState] = useState<Lang>(initialLang);
  const dir = lang === 'ar' ? 'rtl' : 'ltr';

  useEffect(() => {
    document.documentElement.lang = lang;
    document.documentElement.dir = dir;
    try {
      localStorage.setItem(STORAGE_KEY, lang);
    } catch {
      /* ignore */
    }
  }, [lang, dir]);

  const t = useCallback(
    (key: TKey, vars?: Record<string, string | number>) => {
      let node: unknown = DICTS[lang];
      for (const part of key.split('.')) node = (node as Record<string, unknown>)?.[part];
      let out = typeof node === 'string' ? node : key;
      if (vars) for (const [k, v] of Object.entries(vars)) out = out.replaceAll(`{${k}}`, String(v));
      return out;
    },
    [lang],
  );

  const pick = useCallback((v: L10n | null | undefined) => (v ? v[lang] || v.fr || v.en || '' : ''), [lang]);

  const value = useMemo(() => ({ lang, dir, setLang: setLangState, t, pick }) as I18nValue, [lang, dir, t, pick]);
  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>;
}

export function useI18n(): I18nValue {
  const ctx = useContext(I18nContext);
  if (!ctx) throw new Error('useI18n must be used inside I18nProvider');
  return ctx;
}
