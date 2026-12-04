import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api } from '@/lib/api';
import type { Product } from '@/lib/types';
import { useAuth } from './auth';

interface WishlistValue {
  ids: Set<number>;
  has: (id: number) => boolean;
  toggle: (id: number) => Promise<boolean>;
}

const KEY = 'hd_wishlist';
const WishlistContext = createContext<WishlistValue | null>(null);

const loadLocal = (): number[] => {
  try {
    const v = JSON.parse(localStorage.getItem(KEY) ?? '[]');
    return Array.isArray(v) ? v.filter((n) => typeof n === 'number') : [];
  } catch {
    return [];
  }
};
const saveLocal = (ids: number[]) => {
  try {
    localStorage.setItem(KEY, JSON.stringify(ids));
  } catch {
    /* ignore */
  }
};

/** Guests keep favourites in the browser; on sign-in they are merged into the account. */
export function WishlistProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const [ids, setIds] = useState<Set<number>>(() => new Set(loadLocal()));

  useEffect(() => {
    if (!user) {
      setIds(new Set(loadLocal()));
      return;
    }
    let cancelled = false;
    (async () => {
      const local = loadLocal();
      await Promise.all(local.map((id) => api(`/me/wishlist/${id}`, { method: 'PUT' }).catch(() => {})));
      if (local.length) saveLocal([]);
      const list = await api<Product[]>('/me/wishlist').catch(() => []);
      if (!cancelled) setIds(new Set(list.map((p) => p.id)));
    })();
    return () => {
      cancelled = true;
    };
  }, [user]);

  const toggle = useCallback(
    async (id: number) => {
      const adding = !ids.has(id);
      const next = new Set(ids);
      if (adding) next.add(id);
      else next.delete(id);
      setIds(next);
      if (user) {
        await api(`/me/wishlist/${id}`, { method: adding ? 'PUT' : 'DELETE' }).catch(() => setIds(ids));
      } else {
        saveLocal([...next]);
      }
      return adding;
    },
    [ids, user],
  );

  const value = useMemo(() => ({ ids, has: (id: number) => ids.has(id), toggle }), [ids, toggle]);
  return <WishlistContext.Provider value={value}>{children}</WishlistContext.Provider>;
}

export function useWishlist(): WishlistValue {
  const ctx = useContext(WishlistContext);
  if (!ctx) throw new Error('useWishlist must be used inside WishlistProvider');
  return ctx;
}
