import { Injectable, NotFoundException } from '@nestjs/common';
import { DbService, type Param } from '../../common/db.service.js';
import { mediaUrl } from '../../common/mappers.js';
import { slugify } from '../../common/util.js';
import { OrdersService, mapOrder } from '../orders/orders.service.js';
import type { CatalogDto, HideOthersDto, PurgeOthersDto, StockDto } from './integration.schemas.js';

type Texts = { fr?: string | null; ar?: string | null; en?: string | null } | null | undefined;

/** Picks a slug that is not in `taken`, adding -2, -3… when needed. */
function freeSlug(base: string, taken: Set<string>): string {
  const root = base || 'item';
  let slug = root;
  for (let i = 2; taken.has(slug); i++) slug = `${root.slice(0, 74)}-${i}`;
  taken.add(slug);
  return slug;
}

/**
 * Data exchanged with the H Dental POS:
 * - the POS pulls new / updated orders (cursor on updated_at),
 * - pushes order status changes back,
 * - pushes stock levels and prices by SKU (the POS is the stock master).
 * - publishes its catalogue (categories, brands, products, images): the POS chooses what is online.
 * New orders are also pushed to the POS webhook when POS_WEBHOOK_URL is set.
 */
@Injectable()
export class IntegrationService {
  constructor(private readonly db: DbService, private readonly orders: OrdersService) {}

  async ordersSince(updatedSince: string | undefined, limit: number) {
    const since = updatedSince && /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/.test(updatedSince) ? updatedSince.replace('T', ' ') : '1970-01-01 00:00:00';
    const rows = await this.db.all(
      `SELECT o.*, c.token AS conversation_token FROM orders o LEFT JOIN chat_conversations c ON c.id = o.conversation_id
        WHERE o.updated_at >= ? ORDER BY o.updated_at ASC, o.id ASC LIMIT ?`,
      [since, Math.min(Math.max(limit, 1), 200)],
    );
    if (!rows.length) return { data: [], nextCursor: since };

    const ids = rows.map((r) => r.id);
    const marks = ids.map(() => '?').join(',');
    const [items, events] = await Promise.all([
      this.db.all(`SELECT oi.*, p.slug FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id IN (${marks}) ORDER BY oi.id`, ids),
      this.db.all(`SELECT * FROM order_events WHERE order_id IN (${marks}) ORDER BY created_at, id`, ids),
    ]);

    const data = rows.map((o) =>
      mapOrder(
        o,
        items.filter((i) => i.order_id === o.id),
        events.filter((e) => e.order_id === o.id),
      ),
    );
    return { data, nextCursor: rows[rows.length - 1].updated_at as string };
  }

  async setStatus(number: string, status: Parameters<OrdersService['setStatus']>[1], note?: string) {
    const order = await this.orders.byNumber(number);
    return this.orders.setStatus(order.id, status, note);
  }

  async deleteOrder(number: string) {
    const order = await this.db.first<{ id: number; status: string }>('SELECT id, status FROM orders WHERE number = ?', [number]);
    if (!order) throw new NotFoundException({ code: 'ORDER_NOT_FOUND', message: 'Order not found' });
    const statements = [];
    if (order.status !== 'cancelled') {
      statements.push(
        this.db.prepare(
          `UPDATE products SET stock = stock + (SELECT SUM(quantity) FROM order_items oi WHERE oi.order_id = ? AND oi.product_id = products.id),
             sales_count = MAX(0, sales_count - (SELECT SUM(quantity) FROM order_items oi WHERE oi.order_id = ? AND oi.product_id = products.id))
           WHERE id IN (SELECT product_id FROM order_items WHERE order_id = ? AND product_id IS NOT NULL)`,
          [order.id, order.id, order.id],
        ),
      );
    }
    statements.push(
      this.db.prepare('DELETE FROM order_events WHERE order_id = ?', [order.id]),
      this.db.prepare('DELETE FROM order_items WHERE order_id = ?', [order.id]),
      this.db.prepare('DELETE FROM orders WHERE id = ?', [order.id]),
    );
    await this.db.batch(statements);
    return { deleted: true, restocked: order.status !== 'cancelled' };
  }

  async updateStock(dto: StockDto) {
    const skus = dto.items.map((i) => i.sku);
    const known = await this.db.all<{ sku: string }>(`SELECT sku FROM products WHERE sku IN (${skus.map(() => '?').join(',')})`, skus);
    const knownSet = new Set(known.map((k) => k.sku));
    const statements = dto.items
      .filter((i) => knownSet.has(i.sku))
      .map((i) =>
        this.db.prepare(
          `UPDATE products SET stock = ?, price = COALESCE(?, price), is_active = COALESCE(?, is_active), updated_at = datetime('now') WHERE sku = ?`,
          [i.stock, i.price ?? null, i.active === undefined ? null : i.active ? 1 : 0, i.sku],
        ),
      );
    await this.db.batch(statements);
    return { updated: statements.length, unknown: skus.filter((s) => !knownSet.has(s)) };
  }

  async products() {
    const rows = await this.db.all(
      `SELECT p.sku, p.slug, p.name_fr AS name, p.price, p.stock, p.is_active AS active, p.pos_managed, p.image_key,
              c.name_fr AS category, p.updated_at
         FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.sku`,
    );
    return rows.map(({ image_key, pos_managed, ...row }) => ({ ...row, posManaged: !!pos_managed, image: mediaUrl(image_key as string | null) }));
  }

  /**
   * Creates or updates the categories, brands and products sent by the POS, in a handful of
   * queries (D1 limits the number of queries per request): look-ups in bulk, writes in batches.
   */
  async publishCatalog(dto: CatalogDto) {
    const summary = { categories: 0, brands: 0, created: 0, updated: 0 };

    // ---------- Categories (matched by POS reference, else adopted by slug) ----------
    if (dto.categories.length) {
      const refs = dto.categories.map((c) => c.ref);
      const existing = await this.db.all<{ id: number; slug: string; pos_ref: string | null }>(
        `SELECT id, slug, pos_ref FROM categories`,
      );
      const byRef = new Map(existing.filter((c) => c.pos_ref).map((c) => [c.pos_ref as string, c]));
      const bySlug = new Map(existing.filter((c) => !c.pos_ref).map((c) => [c.slug, c]));
      const taken = new Set(existing.map((c) => c.slug));
      const statements = dto.categories.map((c) => {
        const desc = c.description ?? {};
        const params: Param[] = [
          c.name.fr, c.name.ar || c.name.fr, c.name.en || c.name.fr,
          desc.fr ?? null, desc.ar ?? null, desc.en ?? null, c.sortOrder, c.active ? 1 : 0,
        ];
        const match = byRef.get(c.ref) ?? bySlug.get(slugify(c.name.fr));
        if (match) {
          bySlug.delete(match.slug);
          return this.db.prepare(
            `UPDATE categories SET name_fr = ?, name_ar = ?, name_en = ?, description_fr = COALESCE(?, description_fr),
               description_ar = COALESCE(?, description_ar), description_en = COALESCE(?, description_en),
               sort_order = ?, is_active = ?, pos_ref = ? WHERE id = ?`,
            [...params, c.ref, match.id],
          );
        }
        return this.db.prepare(
          `INSERT INTO categories (name_fr, name_ar, name_en, description_fr, description_ar, description_en, sort_order, is_active, pos_ref, slug)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [...params, c.ref, freeSlug(slugify(c.name.fr), taken)],
        );
      });
      await this.db.batch(statements);
      summary.categories = refs.length;
    }

    // ---------- Brands ----------
    if (dto.brands.length) {
      const existing = await this.db.all<{ id: number; slug: string; pos_ref: string | null }>(`SELECT id, slug, pos_ref FROM brands`);
      const byRef = new Map(existing.filter((b) => b.pos_ref).map((b) => [b.pos_ref as string, b]));
      const bySlug = new Map(existing.filter((b) => !b.pos_ref).map((b) => [b.slug, b]));
      const taken = new Set(existing.map((b) => b.slug));
      await this.db.batch(
        dto.brands.map((b) => {
          const match = byRef.get(b.ref) ?? bySlug.get(slugify(b.name));
          if (match) {
            bySlug.delete(match.slug);
            return this.db.prepare(`UPDATE brands SET name = ?, country = COALESCE(?, country), is_active = ?, pos_ref = ? WHERE id = ?`, [
              b.name, b.country ?? null, b.active ? 1 : 0, b.ref, match.id,
            ]);
          }
          return this.db.prepare(`INSERT INTO brands (slug, name, country, is_active, pos_ref) VALUES (?, ?, ?, ?, ?)`, [
            freeSlug(slugify(b.name), taken), b.name, b.country ?? null, b.active ? 1 : 0, b.ref,
          ]);
        }),
      );
      summary.brands = dto.brands.length;
    }

    // ---------- Products (matched by SKU) ----------
    if (dto.products.length) {
      const [categories, brands, products] = await Promise.all([
        this.db.all<{ id: number; pos_ref: string }>(`SELECT id, pos_ref FROM categories WHERE pos_ref IS NOT NULL`),
        this.db.all<{ id: number; pos_ref: string }>(`SELECT id, pos_ref FROM brands WHERE pos_ref IS NOT NULL`),
        this.db.all<{ id: number; sku: string; slug: string }>(`SELECT id, sku, slug FROM products`),
      ]);
      const categoryId = new Map(categories.map((c) => [c.pos_ref, c.id]));
      const brandId = new Map(brands.map((b) => [b.pos_ref, b.id]));
      const bySku = new Map(products.map((p) => [p.sku.toLowerCase(), p]));
      const taken = new Set(products.map((p) => p.slug));
      const statements: D1PreparedStatement[] = [];

      for (const p of dto.products) {
        const short: Texts = p.short;
        const description: Texts = p.description;
        const category = p.categoryRef ? categoryId.get(p.categoryRef) ?? null : null;
        const brand = p.brandRef ? brandId.get(p.brandRef) ?? null : null;
        const images = p.images?.length ? p.images : null;
        const existing = bySku.get(p.sku.toLowerCase());

        if (existing) {
          statements.push(
            this.db.prepare(
              `UPDATE products SET name_fr = ?, name_ar = COALESCE(?, name_ar), name_en = COALESCE(?, name_en),
                 short_fr = COALESCE(?, short_fr), short_ar = COALESCE(?, short_ar), short_en = COALESCE(?, short_en),
                 description_fr = COALESCE(?, description_fr), description_ar = COALESCE(?, description_ar),
                 description_en = COALESCE(?, description_en), category_id = COALESCE(?, category_id),
                 brand_id = COALESCE(?, brand_id), price = ?, compare_at_price = ?, stock = ?, unit = COALESCE(?, unit),
                 badge = ?, is_featured = CASE WHEN ? = 0 THEN 0 WHEN is_featured > 0 THEN is_featured ELSE 1 END,
                 is_active = ?, image_key = COALESCE(?, image_key), pos_managed = 1, updated_at = datetime('now')
               WHERE id = ?`,
              [
                p.name.fr, p.name.ar || null, p.name.en || null,
                short?.fr ?? null, short?.ar ?? null, short?.en ?? null,
                description?.fr ?? null, description?.ar ?? null, description?.en ?? null,
                category, brand, p.price, p.compareAtPrice ?? null, p.stock, p.unit ?? null,
                p.badge ?? null, p.featured ? 1 : 0, p.active ? 1 : 0, images?.[0] ?? null, existing.id,
              ],
            ),
          );
          if (images) statements.push(...this.galleryStatements(String(existing.id), images.slice(1)));
          summary.updated++;
          continue;
        }

        const slug = freeSlug(slugify(`${p.name.fr}-${p.sku}`), taken);
        statements.push(
          this.db.prepare(
            `INSERT INTO products (slug, sku, category_id, brand_id, name_fr, name_ar, name_en, short_fr, short_ar, short_en,
               description_fr, description_ar, description_en, price, compare_at_price, stock, unit, image_key, badge,
               is_featured, is_active, pos_managed)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)`,
            [
              slug, p.sku, category, brand, p.name.fr, p.name.ar || p.name.fr, p.name.en || p.name.fr,
              short?.fr ?? null, short?.ar || short?.fr || null, short?.en || short?.fr || null,
              description?.fr ?? null, description?.ar || description?.fr || null, description?.en || description?.fr || null,
              p.price, p.compareAtPrice ?? null, p.stock, p.unit ?? null, images?.[0] ?? null, p.badge ?? null,
              p.featured ? 1 : 0, p.active ? 1 : 0,
            ],
          ),
        );
        if (images) statements.push(...this.galleryStatements(`(SELECT id FROM products WHERE slug = '${slug.replace(/'/g, "''")}')`, images.slice(1)));
        bySku.set(p.sku.toLowerCase(), { id: 0, sku: p.sku, slug });
        summary.created++;
      }
      await this.db.batch(statements);
    }

    return summary;
  }

  /** Hides every product the POS did not publish (e.g. the demo catalogue), and the categories left empty. */
  async hideOthers(dto: HideOthersDto) {
    const keep = new Set(dto.keepSkus.map((s) => s.toLowerCase()));
    const rows = await this.db.all<{ id: number; sku: string }>(`SELECT id, sku FROM products WHERE is_active = 1`);
    const hide = rows.filter((r) => !keep.has(r.sku.toLowerCase())).map((r) => r.id);
    const statements = [];
    for (let i = 0; i < hide.length; i += 90) {
      const ids = hide.slice(i, i + 90);
      statements.push(this.db.prepare(`UPDATE products SET is_active = 0, updated_at = datetime('now') WHERE id IN (${ids.map(() => '?').join(',')})`, ids));
    }
    if (dto.hideEmptyCategories) {
      statements.push(
        this.db.prepare(
          `UPDATE categories SET is_active = 0 WHERE is_active = 1
             AND NOT EXISTS (SELECT 1 FROM products p WHERE p.category_id = categories.id AND p.is_active = 1)`,
        ),
        this.db.prepare(
          `UPDATE brands SET is_active = 0 WHERE is_active = 1
             AND NOT EXISTS (SELECT 1 FROM products p WHERE p.brand_id = brands.id AND p.is_active = 1)`,
        ),
      );
    }
    await this.db.batch(statements);
    return { hidden: hide.length };
  }

  /**
   * Deletes for good what the POS does not manage (demo catalogue, old articles): products, their photos,
   * reviews and wishlist entries, then the categories and brands left empty that the POS does not use.
   * Past orders keep their lines (name, reference, price).
   */
  async purgeOthers(dto: PurgeOthersDto, deleteMedia: (key: string) => Promise<void>) {
    const keep = new Set(dto.keepSkus.map((s) => s.toLowerCase()));
    const rows = await this.db.all<{ id: number; sku: string; image_key: string | null }>(`SELECT id, sku, image_key FROM products WHERE pos_managed = 0`);
    const doomed = rows.filter((r) => !keep.has(r.sku.toLowerCase()));
    const ids = doomed.map((r) => r.id);

    const imageKeys = new Set<string>(doomed.map((r) => r.image_key).filter((k): k is string => !!k));
    for (let i = 0; i < ids.length; i += 90) {
      const chunk = ids.slice(i, i + 90);
      const gallery = await this.db.all<{ image_key: string }>(`SELECT image_key FROM product_images WHERE product_id IN (${chunk.map(() => '?').join(',')})`, chunk);
      gallery.forEach((g) => imageKeys.add(g.image_key));
    }

    const statements = [];
    for (let i = 0; i < ids.length; i += 90) {
      const chunk = ids.slice(i, i + 90);
      statements.push(this.db.prepare(`DELETE FROM products WHERE id IN (${chunk.map(() => '?').join(',')})`, chunk));
    }
    if (statements.length) await this.db.batch(statements);

    const emptyCategories = await this.db.all<{ id: number; image_key: string | null }>(
      `SELECT id, image_key FROM categories WHERE pos_ref IS NULL AND NOT EXISTS (SELECT 1 FROM products p WHERE p.category_id = categories.id)`,
    );
    const emptyBrands = await this.db.all<{ id: number; logo_key: string | null }>(
      `SELECT id, logo_key FROM brands WHERE pos_ref IS NULL AND NOT EXISTS (SELECT 1 FROM products p WHERE p.brand_id = brands.id)`,
    );
    emptyCategories.forEach((c) => c.image_key && imageKeys.add(c.image_key));
    emptyBrands.forEach((b) => b.logo_key && imageKeys.add(b.logo_key));

    const cleanup = [];
    if (emptyCategories.length) cleanup.push(this.db.prepare(`DELETE FROM categories WHERE id IN (${emptyCategories.map(() => '?').join(',')})`, emptyCategories.map((c) => c.id)));
    if (emptyBrands.length) cleanup.push(this.db.prepare(`DELETE FROM brands WHERE id IN (${emptyBrands.map(() => '?').join(',')})`, emptyBrands.map((b) => b.id)));
    if (cleanup.length) await this.db.batch(cleanup);

    // Photos still used elsewhere (a POS product, an order line) stay in storage.
    let images = 0;
    for (const key of imageKeys) {
      if (/^https?:\/\//.test(key) || key.startsWith('/')) continue;
      const used = await this.db.first<{ n: number }>(
        `SELECT (SELECT COUNT(*) FROM products WHERE image_key = ?) + (SELECT COUNT(*) FROM product_images WHERE image_key = ?)
              + (SELECT COUNT(*) FROM categories WHERE image_key = ?) + (SELECT COUNT(*) FROM brands WHERE logo_key = ?)
              + (SELECT COUNT(*) FROM order_items WHERE image_key = ?) AS n`,
        [key, key, key, key, key],
      );
      if ((used?.n ?? 0) === 0) {
        await deleteMedia(key).catch(() => undefined);
        images++;
      }
    }

    return { products: ids.length, categories: emptyCategories.length, brands: emptyBrands.length, images };
  }

  /** `id` is a numeric id or a sub-query built from an escaped slug, never raw input. */
  private galleryStatements(id: string, keys: string[]) {
    return [
      this.db.prepare(`DELETE FROM product_images WHERE product_id = ${id}`),
      ...keys.map((key, i) => this.db.prepare(`INSERT INTO product_images (product_id, image_key, sort_order) VALUES (${id}, ?, ?)`, [key, i])),
    ];
  }
}
