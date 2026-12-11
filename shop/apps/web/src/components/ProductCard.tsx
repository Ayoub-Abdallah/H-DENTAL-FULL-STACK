import { Link, useNavigate } from 'react-router-dom';
import { Heart, ShoppingCart } from 'lucide-react';
import { useI18n } from '@/i18n';
import { cx } from '@/lib/format';
import type { Product } from '@/lib/types';
import { useCart } from '@/store/cart';
import { useToast } from '@/store/toast';
import { useWishlist } from '@/store/wishlist';
import { Price, Stars } from './ui';
import { ProductPlaceholder } from './Logo';

export function ProductBadge({ badge, className }: { badge: Product['badge']; className?: string }) {
  const { t } = useI18n();
  if (!badge) return null;
  const label = badge === 'top' ? t('product.badgeTop') : badge === 'new' ? t('product.badgeNew') : t('product.badgePromo');
  return (
    <span
      className={cx(
        'inline-flex items-center rounded-full px-2.5 py-[3px] font-display text-[11px] font-semibold',
        badge === 'top' && 'bg-gradient-to-r from-[#34c3ec] to-[#0f96c7] text-white shadow-[0_6px_14px_-6px_rgba(15,150,199,0.8)]',
        badge === 'new' && 'border border-primary-100 bg-primary-50 text-primary-600',
        badge === 'promo' && 'bg-gradient-to-r from-[#ff8a3d] to-[#ff5a5f] text-white',
        className,
      )}
    >
      {label}
    </span>
  );
}

export function WishlistButton({ productId, className }: { productId: number; className?: string }) {
  const { t } = useI18n();
  const wishlist = useWishlist();
  const active = wishlist.has(productId);
  return (
    <button
      type="button"
      onClick={(e) => {
        e.preventDefault();
        e.stopPropagation();
        wishlist.toggle(productId);
      }}
      className={cx(
        'flex size-8 items-center justify-center rounded-full transition hover:bg-primary-50',
        active ? 'text-[#ff4d6d]' : 'text-navy-700/80 hover:text-primary-600',
        className,
      )}
      aria-pressed={active}
      aria-label={active ? t('product.removeWishlist') : t('product.addWishlist')}
      title={active ? t('product.removeWishlist') : t('product.addWishlist')}
    >
      <Heart className="size-[18px]" strokeWidth={1.8} fill={active ? 'currentColor' : 'none'} />
    </button>
  );
}

export function useAddToCart() {
  const { t } = useI18n();
  const navigate = useNavigate();
  const cart = useCart();
  const toast = useToast();
  return (p: Product, qty = 1) => {
    cart.add(p, qty);
    toast({ kind: 'success', message: t('product.added'), action: { label: t('nav.cart'), onClick: () => navigate('/panier') } });
  };
}

export function ProductCard({ product, className }: { product: Product; className?: string }) {
  const { t, pick } = useI18n();
  const addToCart = useAddToCart();
  const out = product.stock <= 0;
  return (
    <article
      className={cx(
        'group @container card relative flex h-full flex-col p-4 pb-4 transition-all duration-300 hover:-translate-y-1 hover:shadow-[var(--shadow-card-hover)] sm:p-[18px]',
        className,
      )}
    >
      <div className="absolute inset-x-4 top-4 z-10 flex items-start justify-between sm:inset-x-[18px]">
        <ProductBadge badge={product.badge} />
        <WishlistButton productId={product.id} className="-me-1.5 -mt-1 ms-auto" />
      </div>
      <Link to={`/produit/${product.slug}`} className="flex flex-1 flex-col" aria-label={pick(product.name)}>
        <div className="mt-4 mb-3 flex h-[136px] items-center justify-center overflow-hidden">
          {product.image ? (
            <img
              src={product.image}
              alt={pick(product.name)}
              loading="lazy"
              className="max-h-full max-w-full object-contain mix-blend-multiply transition-transform duration-500 group-hover:scale-[1.05]"
            />
          ) : (
            <ProductPlaceholder />
          )}
        </div>
        <h3 className="line-clamp-2 min-h-[44px] font-sans text-[14.5px] leading-[22px] font-normal text-navy-800">{pick(product.name)}</h3>
        <div className="mt-2 flex h-4 items-center gap-1.5 text-[11.5px] text-muted">
          {product.reviewCount > 0 && (
            <>
              <Stars value={product.rating} />
              <span dir="ltr" className="truncate">
                {product.rating.toFixed(1)} ({product.reviewCount} {t('product.reviews')})
              </span>
            </>
          )}
        </div>
        <div className="mt-2.5 mb-3.5 flex flex-wrap items-baseline gap-x-2">
          <Price amount={product.price} className="font-display text-[20px] font-bold tracking-[-0.01em] text-primary-600" />
          {product.price !== null && product.compareAtPrice && product.compareAtPrice > product.price && (
            <Price amount={product.compareAtPrice} className="text-[13px] text-subtle line-through" />
          )}
        </div>
      </Link>
      <button type="button" className="btn-solid h-[42px] w-full !px-2 text-[13px] whitespace-nowrap @[170px]:text-sm" disabled={out} onClick={() => addToCart(product)}>
        <ShoppingCart className="hidden size-[17px] shrink-0 @[170px]:block" strokeWidth={2} />
        {out ? t('product.outOfStock') : t('product.addToCart')}
      </button>
    </article>
  );
}

export function ProductCardSkeleton() {
  return (
    <div className="card flex h-full animate-pulse flex-col p-[18px]">
      <div className="mt-5 mb-4 h-[150px] rounded-xl bg-sky-soft" />
      <div className="h-4 w-4/5 rounded bg-sky-soft" />
      <div className="mt-2 h-4 w-1/2 rounded bg-sky-soft" />
      <div className="mt-4 h-6 w-2/5 rounded bg-sky-soft" />
      <div className="mt-4 h-[42px] rounded-[10px] bg-sky-soft" />
    </div>
  );
}
