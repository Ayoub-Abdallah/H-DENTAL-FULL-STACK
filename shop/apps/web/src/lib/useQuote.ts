import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from './api';
import type { Quote } from './types';
import { useCart } from '@/store/cart';

/** Prices the cart server-side and silently fixes stale quantities/prices. */
export function useQuote(country = 'DZ') {
  const cart = useCart();
  const [adjusted, setAdjusted] = useState(false);
  const key = cart.items.map((i) => `${i.productId}:${i.quantity}`).join(',');
  const query = useQuery({
    queryKey: ['quote', key, country],
    queryFn: () => api<Quote>('/cart/quote', { method: 'POST', json: { items: cart.items.map(({ productId, quantity }) => ({ productId, quantity })), country } }),
    enabled: cart.items.length > 0,
    staleTime: 10_000,
  });

  useEffect(() => {
    const q = query.data;
    if (!q) return;
    let changed = false;
    const next = cart.items
      .map((item) => {
        const issue = q.issues.find((i) => i.productId === item.productId);
        const line = q.lines.find((l) => l.productId === item.productId);
        if (issue?.code === 'UNAVAILABLE' || (issue && issue.available <= 0)) {
          changed = true;
          return null;
        }
        let updated = item;
        if (issue?.code === 'INSUFFICIENT_STOCK') {
          changed = true;
          updated = { ...updated, quantity: issue.available };
        }
        if (line && (line.unitPrice !== item.price || line.stock !== item.stock)) {
          updated = { ...updated, price: line.unitPrice, stock: line.stock };
          if (line.unitPrice !== item.price) changed = true;
        }
        return updated;
      })
      .filter(Boolean) as typeof cart.items;
    if (changed || next.some((n, i) => n !== cart.items[i])) {
      cart.replace(next);
      if (changed) setAdjusted(true);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [query.data]);

  return { ...query, adjusted, quote: query.data && query.data.issues.length === 0 ? query.data : undefined };
}
