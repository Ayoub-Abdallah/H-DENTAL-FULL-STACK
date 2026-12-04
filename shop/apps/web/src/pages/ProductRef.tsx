import { useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { api, qs } from '@/lib/api';
import type { ProductList } from '@/lib/types';
import { PageLoader } from '@/components/ui';

/**
 * /ref/:sku opens the product page of a reference (links sent by the
 * assistant on the site and on WhatsApp). Falls back to the search results.
 */
export default function ProductRef() {
  const { sku = '' } = useParams();
  const navigate = useNavigate();

  useEffect(() => {
    let cancelled = false;
    api<ProductList>(`/products${qs({ q: sku, limit: 12 })}`)
      .then((list) => {
        if (cancelled) return;
        const match = list.items.find((product) => product.sku?.toLowerCase() === sku.toLowerCase());
        navigate(match ? `/produit/${match.slug}` : `/produits${qs({ q: sku })}`, { replace: true });
      })
      .catch(() => !cancelled && navigate(`/produits${qs({ q: sku })}`, { replace: true }));
    return () => {
      cancelled = true;
    };
  }, [sku, navigate]);

  return <PageLoader />;
}
