import { ConflictException, Injectable, NotFoundException } from '@nestjs/common';
import { DbService, type Param } from '../../common/db.service.js';
import { mapBrand, mapCategory, mediaUrl } from '../../common/mappers.js';
import { likeEscape, slugify, toInt } from '../../common/util.js';
import { CatalogService } from '../catalog/catalog.service.js';
import { mapOrder } from '../orders/orders.service.js';
import type { BrandInput, CategoryInput, ProductInput } from './admin.schemas.js';

function uniqueError(err: unknown): never {
  const msg = String(err);
  if (msg.includes('UNIQUE constraint failed')) {
    const field = msg.includes('.sku') ? 'sku' : 'slug';
    throw new ConflictException({ code: 'DUPLICATE', message: `This ${field} is already used`, fields: { [field]: 'Already used' } });
  }
  throw err;
}

@Injectable()
export class AdminService {
  constructor(private readonly db: DbService, private readonly catalog: CatalogService) {}

  // ---------- Dashboard ----------
  async stats() {
    const [totals, byStatus, daily, top, lowStock, recent] = await Promise.all([
      this.db.first(
        `SELECT
           (SELECT COALESCE(SUM(total), 0) FROM orders WHERE status != 'cancelled') AS revenue,
           (SELECT COUNT(*) FROM orders) AS orders,
           (SELECT COUNT(*) FROM orders WHERE status = 'pending') AS pending,
           (SELECT COUNT(*) FROM users WHERE role = 'customer') AS customers,
           (SELECT COUNT(*) FROM products WHERE is_active = 1) AS products,
           (SELECT COUNT(*) FROM messages WHERE is_read = 0) AS unread_messages,
           (SELECT COALESCE(SUM(total), 0) FROM orders WHERE status != 'cancelled' AND created_at >= datetime('now', '-30 days')) AS revenue_30d,
           (SELECT COUNT(*) FROM orders WHERE created_at >= datetime('now', '-30 days')) AS orders_30d`,
      ),
      this.db.all('SELECT status, COUNT(*) AS n FROM orders GROUP BY status'),
      this.db.all(
        `SELECT date(created_at) AS day, COUNT(*) AS orders, COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total END), 0) AS revenue
           FROM orders WHERE created_at >= date('now', '-29 days') GROUP BY day ORDER BY day`,
      ),
      this.db.all(
        `SELECT oi.product_id, oi.name, oi.image_key, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS revenue
           FROM order_items oi JOIN orders o ON o.id = oi.order_id
          WHERE o.status != 'cancelled' GROUP BY oi.product_id, oi.name ORDER BY qty DESC LIMIT 5`,
      ),
      this.db.all('SELECT id, sku, name_fr, stock, image_key FROM products WHERE is_active = 1 AND stock <= 10 ORDER BY stock LIMIT 8'),
      this.db.all(
        `SELECT o.*, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS item_count
           FROM orders o ORDER BY o.created_at DESC, o.id DESC LIMIT 8`,
      ),
    ]);
    // Fill the 30-day series so the chart has no gaps.
    const map = new Map(daily.map((d) => [d.day, d]));
    const series = [];
    for (let i = 29; i >= 0; i--) {
      const day = new Date(Date.now() - i * 86400000).toISOString().slice(0, 10);
      const d = map.get(day);
      series.push({ day, orders: d?.orders ?? 0, revenue: d?.revenue ?? 0 });
    }
    return {
      totals: {
        revenue: totals?.revenue ?? 0,
        orders: totals?.orders ?? 0,
        pending: totals?.pending ?? 0,
        customers: totals?.customers ?? 0,
        products: totals?.products ?? 0,
        unreadMessages: totals?.unread_messages ?? 0,
        revenue30d: totals?.revenue_30d ?? 0,
        orders30d: totals?.orders_30d ?? 0,
      },
      byStatus: Object.fromEntries(byStatus.map((s) => [s.status, s.n])),
      series,
      topProducts: top.map((t) => ({ productId: t.product_id, name: t.name, image: mediaUrl(t.image_key), quantity: t.qty, revenue: t.revenue })),
      lowStock: lowStock.map((p) => ({ id: p.id, sku: p.sku, name: p.name_fr, stock: p.stock, image: mediaUrl(p.image_key) })),
      recentOrders: recent.map((o) => mapOrder(o)),
    };
  }

  // ---------- Products ----------
  private productParams(dto: ProductInput, slug: string): Param[] {
    return [
      slug,
      dto.sku,
      dto.categoryId ?? null,
      dto.brandId ?? null,
      dto.name.fr,
      dto.name.ar,
      dto.name.en,
      dto.short?.fr ?? null,
      dto.short?.ar ?? null,
      dto.short?.en ?? null,
      dto.description?.fr ?? null,
      dto.description?.ar ?? null,
      dto.description?.en ?? null,
      JSON.stringify(dto.specs ?? []),
      dto.price,
      dto.compareAtPrice ?? null,
      dto.stock,
      dto.unit ?? null,
      dto.imageKey ?? null,
      dto.badge ?? null,
      dto.isFeatured ? 1 : 0,
      dto.isActive ? 1 : 0,
    ];
  }

  private galleryStatements(productId: number | string, gallery: string[]) {
    const idExpr = typeof productId === 'number' ? '?' : productId;
    return [
      this.db.prepare(`DELETE FROM product_images WHERE product_id = ${idExpr}`, typeof productId === 'number' ? [productId] : []),
      ...gallery.map((key, i) =>
        this.db.prepare(
          `INSERT INTO product_images (product_id, image_key, sort_order) VALUES (${idExpr}, ?, ?)`,
          typeof productId === 'number' ? [productId, key, i] : [key, i],
        ),
      ),
    ];
  }

  async createProduct(dto: ProductInput) {
    const slug = dto.slug || slugify(`${dto.name.fr}-${dto.sku}`);
    const idExpr = `(SELECT id FROM products WHERE slug = '${slug.replace(/'/g, "''")}')`;
    try {
      await this.db.batch([
        this.db.prepare(
          `INSERT INTO products (slug, sku, category_id, brand_id, name_fr, name_ar, name_en, short_fr, short_ar, short_en,
             description_fr, description_ar, description_en, specs, price, compare_at_price, stock, unit, image_key, badge,
             is_featured, is_active)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          this.productParams(dto, slug),
        ),
        ...this.galleryStatements(idExpr, dto.gallery),
      ]);
    } catch (err) {
      uniqueError(err);
    }
    const row = await this.db.first<{ id: number }>('SELECT id FROM products WHERE slug = ?', [slug]);
    return this.catalog.productById(row!.id, true);
  }

  async updateProduct(id: number, dto: ProductInput) {
    const existing = await this.db.first<{ slug: string }>('SELECT slug FROM products WHERE id = ?', [id]);
    if (!existing) throw new NotFoundException({ code: 'PRODUCT_NOT_FOUND', message: 'Product not found' });
    const slug = dto.slug || existing.slug;
    try {
      await this.db.batch([
        this.db.prepare(
          `UPDATE products SET slug = ?, sku = ?, category_id = ?, brand_id = ?, name_fr = ?, name_ar = ?, name_en = ?,
             short_fr = ?, short_ar = ?, short_en = ?, description_fr = ?, description_ar = ?, description_en = ?, specs = ?,
             price = ?, compare_at_price = ?, stock = ?, unit = ?, image_key = ?, badge = ?,
             -- keep the existing carousel position (weight) of an already-featured product
             is_featured = CASE WHEN ? = 0 THEN 0 WHEN is_featured > 0 THEN is_featured ELSE 1 END, is_active = ?,
             updated_at = datetime('now')
           WHERE id = ?`,
          [...this.productParams(dto, slug), id],
        ),
        ...this.galleryStatements(id, dto.gallery),
      ]);
    } catch (err) {
      uniqueError(err);
    }
    return this.catalog.productById(id, true);
  }

  async deleteProduct(id: number) {
    const res = await this.db.run('DELETE FROM products WHERE id = ?', [id]);
    if (!res.meta.changes) throw new NotFoundException({ code: 'PRODUCT_NOT_FOUND', message: 'Product not found' });
    return { ok: true };
  }

  // ---------- Categories ----------
  async saveCategory(dto: CategoryInput, id?: number) {
    const slug = dto.slug || slugify(dto.name.fr);
    const params: Param[] = [
      slug,
      dto.name.fr,
      dto.name.ar,
      dto.name.en,
      dto.description?.fr ?? null,
      dto.description?.ar ?? null,
      dto.description?.en ?? null,
      dto.imageKey ?? null,
      dto.sortOrder,
      dto.isActive ? 1 : 0,
    ];
    try {
      if (id) {
        const res = await this.db.run(
          `UPDATE categories SET slug = ?, name_fr = ?, name_ar = ?, name_en = ?, description_fr = ?, description_ar = ?,
             description_en = ?, image_key = ?, sort_order = ?, is_active = ? WHERE id = ?`,
          [...params, id],
        );
        if (!res.meta.changes) throw new NotFoundException({ code: 'CATEGORY_NOT_FOUND', message: 'Category not found' });
      } else {
        id = await this.db.insert(
          `INSERT INTO categories (slug, name_fr, name_ar, name_en, description_fr, description_ar, description_en, image_key,
             sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          params,
        );
      }
    } catch (err) {
      if (err instanceof NotFoundException) throw err;
      uniqueError(err);
    }
    return mapCategory((await this.db.first('SELECT * FROM categories WHERE id = ?', [id!]))!);
  }

  async deleteCategory(id: number) {
    const res = await this.db.run('DELETE FROM categories WHERE id = ?', [id]);
    if (!res.meta.changes) throw new NotFoundException({ code: 'CATEGORY_NOT_FOUND', message: 'Category not found' });
    return { ok: true };
  }

  // ---------- Brands ----------
  async saveBrand(dto: BrandInput, id?: number) {
    const slug = dto.slug || slugify(dto.name);
    const params: Param[] = [slug, dto.name, dto.logoKey ?? null, dto.country ?? null, dto.website ?? null, dto.sortOrder, dto.isActive ? 1 : 0];
    try {
      if (id) {
        const res = await this.db.run(
          'UPDATE brands SET slug = ?, name = ?, logo_key = ?, country = ?, website = ?, sort_order = ?, is_active = ? WHERE id = ?',
          [...params, id],
        );
        if (!res.meta.changes) throw new NotFoundException({ code: 'BRAND_NOT_FOUND', message: 'Brand not found' });
      } else {
        id = await this.db.insert(
          'INSERT INTO brands (slug, name, logo_key, country, website, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)',
          params,
        );
      }
    } catch (err) {
      if (err instanceof NotFoundException) throw err;
      uniqueError(err);
    }
    return mapBrand((await this.db.first('SELECT * FROM brands WHERE id = ?', [id!]))!);
  }

  async deleteBrand(id: number) {
    const res = await this.db.run('DELETE FROM brands WHERE id = ?', [id]);
    if (!res.meta.changes) throw new NotFoundException({ code: 'BRAND_NOT_FOUND', message: 'Brand not found' });
    return { ok: true };
  }

  // ---------- Orders ----------
  async orders(query: { status?: string; q?: string; page?: string; limit?: string }) {
    const where: string[] = [];
    const params: Param[] = [];
    if (query.status) {
      where.push('o.status = ?');
      params.push(query.status);
    }
    if (query.q?.trim()) {
      const like = `%${likeEscape(query.q.trim())}%`;
      where.push("(o.number LIKE ? ESCAPE '\\' OR o.customer_name LIKE ? ESCAPE '\\' OR o.phone LIKE ? ESCAPE '\\' OR o.email LIKE ? ESCAPE '\\')");
      params.push(like, like, like, like);
    }
    const whereSql = where.length ? `WHERE ${where.join(' AND ')}` : '';
    const limit = Math.min(Math.max(toInt(query.limit, 20), 1), 100);
    const page = Math.max(toInt(query.page, 1), 1);
    const [count, rows] = await Promise.all([
      this.db.first<{ n: number }>(`SELECT COUNT(*) AS n FROM orders o ${whereSql}`, params),
      this.db.all(
        `SELECT o.*, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS item_count
           FROM orders o ${whereSql} ORDER BY o.created_at DESC, o.id DESC LIMIT ? OFFSET ?`,
        [...params, limit, (page - 1) * limit],
      ),
    ]);
    const total = count?.n ?? 0;
    return { items: rows.map((o) => mapOrder(o)), total, page, limit, pages: Math.max(Math.ceil(total / limit), 1) };
  }

  // ---------- Customers ----------
  async customers(query: { q?: string; page?: string; limit?: string }) {
    const params: Param[] = [];
    let whereSql = '';
    if (query.q?.trim()) {
      const like = `%${likeEscape(query.q.trim())}%`;
      whereSql = "WHERE u.full_name LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\' OR u.phone LIKE ? ESCAPE '\\' OR u.company LIKE ? ESCAPE '\\'";
      params.push(like, like, like, like);
    }
    const limit = Math.min(Math.max(toInt(query.limit, 20), 1), 100);
    const page = Math.max(toInt(query.page, 1), 1);
    const [count, rows] = await Promise.all([
      this.db.first<{ n: number }>(`SELECT COUNT(*) AS n FROM users u ${whereSql}`, params),
      this.db.all(
        `SELECT u.id, u.email, u.full_name, u.phone, u.company, u.role, u.wilaya, u.is_active, u.created_at,
                (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS order_count,
                (SELECT COALESCE(SUM(total), 0) FROM orders o WHERE o.user_id = u.id AND o.status != 'cancelled') AS total_spent
           FROM users u ${whereSql} ORDER BY u.created_at DESC, u.id DESC LIMIT ? OFFSET ?`,
        [...params, limit, (page - 1) * limit],
      ),
    ]);
    const total = count?.n ?? 0;
    return {
      items: rows.map((u) => ({
        id: u.id,
        email: u.email,
        fullName: u.full_name,
        phone: u.phone,
        company: u.company,
        role: u.role,
        wilaya: u.wilaya,
        isActive: !!u.is_active,
        createdAt: u.created_at,
        orderCount: u.order_count,
        totalSpent: u.total_spent,
      })),
      total,
      page,
      limit,
      pages: Math.max(Math.ceil(total / limit), 1),
    };
  }

  async patchCustomer(id: number, currentUserId: number, dto: { role?: string; isActive?: boolean }) {
    if (id === currentUserId) throw new ConflictException({ code: 'SELF_EDIT', message: 'You cannot change your own account here' });
    const sets: string[] = [];
    const params: Param[] = [];
    if (dto.role) {
      sets.push('role = ?');
      params.push(dto.role);
    }
    if (dto.isActive !== undefined) {
      sets.push('is_active = ?');
      params.push(dto.isActive ? 1 : 0);
    }
    if (sets.length) await this.db.run(`UPDATE users SET ${sets.join(', ')} WHERE id = ?`, [...params, id]);
    return { ok: true };
  }

  // ---------- Messages ----------
  async messages() {
    const rows = await this.db.all('SELECT * FROM messages ORDER BY created_at DESC, id DESC LIMIT 200');
    return rows.map((m) => ({
      id: m.id,
      name: m.name,
      email: m.email,
      phone: m.phone,
      subject: m.subject,
      message: m.message,
      isRead: !!m.is_read,
      createdAt: m.created_at,
    }));
  }
}
