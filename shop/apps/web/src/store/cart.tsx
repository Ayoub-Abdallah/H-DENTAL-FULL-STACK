import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import type { L10n } from '@/i18n';
import type { Product } from '@/lib/types';

export interface CartItem {
  productId: number;
  quantity: number;
  // Snapshot for instant rendering; prices are always re-validated by /api/cart/quote.
  slug: string;
  name: L10n;
  image: string | null;
  price: number;
  stock: number;
}

interface CartValue {
  items: CartItem[];
  count: number;
  subtotal: number;
  add: (p: Product, quantity?: number) => void;
  setQuantity: (productId: number, quantity: number) => void;
  remove: (productId: number) => void;
  clear: () => void;
  replace: (items: CartItem[]) => void;
}

const KEY = 'hd_cart';
const CartContext = createContext<CartValue | null>(null);

function load(): CartItem[] {
  try {
    const raw = JSON.parse(localStorage.getItem(KEY) ?? '[]');
    return Array.isArray(raw) ? raw.filter((i) => i && typeof i.productId === 'number' && i.quantity > 0) : [];
  } catch {
    return [];
  }
}

export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartItem[]>(load);

  useEffect(() => {
    try {
      localStorage.setItem(KEY, JSON.stringify(items));
    } catch {
      /* ignore */
    }
  }, [items]);

  // Keep several tabs in sync.
  useEffect(() => {
    const onStorage = (e: StorageEvent) => e.key === KEY && setItems(load());
    window.addEventListener('storage', onStorage);
    return () => window.removeEventListener('storage', onStorage);
  }, []);

  const add = useCallback((p: Product, quantity = 1) => {
    setItems((all) => {
      const existing = all.find((i) => i.productId === p.id);
      const max = Math.max(p.stock, 0);
      if (existing) {
        return all.map((i) => (i.productId === p.id ? { ...i, quantity: Math.min(i.quantity + quantity, max || i.quantity), price: p.price, stock: p.stock } : i));
      }
      return [
        ...all,
        { productId: p.id, quantity: Math.min(quantity, max), slug: p.slug, name: p.name, image: p.image, price: p.price, stock: p.stock },
      ];
    });
  }, []);

  const setQuantity = useCallback((productId: number, quantity: number) => {
    setItems((all) => all.map((i) => (i.productId === productId ? { ...i, quantity: Math.max(1, Math.min(quantity, i.stock || quantity)) } : i)));
  }, []);

  const value = useMemo<CartValue>(
    () => ({
      items,
      count: items.reduce((s, i) => s + i.quantity, 0),
      subtotal: items.reduce((s, i) => s + i.quantity * i.price, 0),
      add,
      setQuantity,
      remove: (id) => setItems((all) => all.filter((i) => i.productId !== id)),
      clear: () => setItems([]),
      replace: setItems,
    }),
    [items, add, setQuantity],
  );
  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartValue {
  const ctx = useContext(CartContext);
  if (!ctx) throw new Error('useCart must be used inside CartProvider');
  return ctx;
}
