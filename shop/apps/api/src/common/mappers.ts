export type L10n = { fr: string; ar: string; en: string };

export function mediaUrl(key: string | null | undefined): string | null {
  if (!key) return null;
  if (/^https?:\/\//.test(key) || key.startsWith('/')) return key;
  return `/api/media/${key}`;
}

export function l10n(row: Record<string, any>, field: string): L10n {
  return { fr: row[`${field}_fr`] ?? '', ar: row[`${field}_ar`] ?? '', en: row[`${field}_en`] ?? '' };
}

export function mapCategory(r: Record<string, any>) {
  return {
    id: r.id,
    slug: r.slug,
    name: l10n(r, 'name'),
    description: l10n(r, 'description'),
    image: mediaUrl(r.image_key),
    imageKey: r.image_key,
    sortOrder: r.sort_order,
    isActive: !!r.is_active,
    productCount: r.product_count ?? undefined,
  };
}

export function mapBrand(r: Record<string, any>) {
  return {
    id: r.id,
    slug: r.slug,
    name: r.name,
    logo: mediaUrl(r.logo_key),
    logoKey: r.logo_key,
    country: r.country,
    website: r.website,
    sortOrder: r.sort_order,
    isActive: !!r.is_active,
    productCount: r.product_count ?? undefined,
  };
}

/** Product as shown to visitors when the shop hides prices ("prix sur demande"). */
export function withoutPrice<T extends { price: unknown; compareAtPrice?: unknown }>(product: T): T {
  return { ...product, price: null, compareAtPrice: null, priceHidden: true };
}

/** Order as shown to the customer when the shop hides prices: quantities only, amounts confirmed by the team. */
export function withoutOrderPrices<T extends Record<string, any>>(order: T): T {
  return {
    ...order,
    subtotal: null,
    shippingFee: null,
    total: null,
    pricesHidden: true,
    items: Array.isArray(order.items) ? order.items.map((item: Record<string, any>) => ({ ...item, unitPrice: null, lineTotal: null })) : order.items,
  };
}

export function mapProduct(r: Record<string, any>, images: string[] = []) {
  let specs: unknown = [];
  try {
    specs = JSON.parse(r.specs || '[]');
  } catch {
    specs = [];
  }
  const main = mediaUrl(r.image_key);
  return {
    id: r.id,
    slug: r.slug,
    sku: r.sku,
    name: l10n(r, 'name'),
    short: l10n(r, 'short'),
    description: l10n(r, 'description'),
    specs,
    price: r.price,
    compareAtPrice: r.compare_at_price ?? null,
    stock: r.stock,
    unit: r.unit,
    image: main,
    imageKey: r.image_key,
    images: [main, ...images.map(mediaUrl)].filter(Boolean) as string[],
    badge: r.badge ?? null,
    isFeatured: !!r.is_featured,
    isActive: !!r.is_active,
    posManaged: !!r.pos_managed,
    rating: Math.round((r.rating ?? 0) * 10) / 10,
    reviewCount: r.review_count ?? 0,
    salesCount: r.sales_count ?? 0,
    category: r.category_id
      ? { id: r.category_id, slug: r.category_slug, name: { fr: r.category_name_fr, ar: r.category_name_ar, en: r.category_name_en } }
      : null,
    brand: r.brand_id ? { id: r.brand_id, slug: r.brand_slug, name: r.brand_name } : null,
    createdAt: r.created_at,
    updatedAt: r.updated_at,
  };
}
export type ProductDto = ReturnType<typeof mapProduct>;
