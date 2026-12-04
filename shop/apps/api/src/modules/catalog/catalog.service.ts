import { Injectable, NotFoundException } from '@nestjs/common';
import { DbService, type Param } from '../../common/db.service.js';
import { mapBrand, mapCategory, mapProduct } from '../../common/mappers.js';
import { likeEscape, toInt } from '../../common/util.js';

export const PRODUCT_SELECT = `
  SELECT p.*,
         c.slug AS category_slug, c.name_fr AS category_name_fr, c.name_ar AS category_name_ar, c.name_en AS category_name_en,
         b.slug AS brand_slug, b.name AS brand_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id`;

const SORTS: Record<string, string> = {
  popular: 'p.is_featured DESC, p.sales_count DESC, p.review_count DESC, p.id DESC',
  newest: 'p.created_at DESC, p.id DESC',
  price_asc: 'p.price ASC',
  price_desc: 'p.price DESC',
  rating: 'p.rating DESC, p.review_count DESC',
  name: 'p.name_fr COLLATE NOCASE ASC',
};

export interface ProductQuery {
  q?: string;
  category?: string;
  brand?: string;
  min?: string;
  max?: string;
  sort?: string;
  page?: string;
  limit?: string;
  featured?: string;
  inStock?: string;
  badge?: string;
  status?: string; // admin: active | inactive | all
  ids?: string;
}

@Injectable()
export class CatalogService {
  constructor(private readonly db: DbService) {}

  async categories(includeInactive = false) {
    const rows = await this.db.all(
      `SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) AS product_count
         FROM categories c ${includeInactive ? '' : 'WHERE c.is_active = 1'}
        ORDER BY c.sort_order, c.id`,
    );
    return rows.map(mapCategory);
  }

  async category(slug: string) {
    const row = await this.db.first('SELECT * FROM categories WHERE slug = ? AND is_active = 1', [slug]);
    if (!row) throw new NotFoundException({ code: 'CATEGORY_NOT_FOUND', message: 'Category not found' });
    return mapCategory(row);
  }

  async brands(includeInactive = false) {
    const rows = await this.db.all(
      `SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.is_active = 1) AS product_count
         FROM brands b ${includeInactive ? '' : 'WHERE b.is_active = 1'}
        ORDER BY b.sort_order, b.name`,
    );
    return rows.map(mapBrand);
  }

  async products(query: ProductQuery, admin = false) {
    const where: string[] = [];
    const params: Param[] = [];

    if (!admin || query.status === 'active') where.push('p.is_active = 1');
    else if (query.status === 'inactive') where.push('p.is_active = 0');

    const q = query.q?.trim();
    if (q) {
      const terms = q.split(/\s+/).filter(Boolean).slice(0, 6);
      for (const term of terms) {
        const like = `%${likeEscape(term)}%`;
        where.push(
          `(p.name_fr LIKE ? ESCAPE '\\' OR p.name_en LIKE ? ESCAPE '\\' OR p.name_ar LIKE ? ESCAPE '\\'
            OR p.sku LIKE ? ESCAPE '\\' OR b.name LIKE ? ESCAPE '\\' OR c.name_fr LIKE ? ESCAPE '\\'
            OR c.name_en LIKE ? ESCAPE '\\' OR c.name_ar LIKE ? ESCAPE '\\' OR p.short_fr LIKE ? ESCAPE '\\')`,
        );
        params.push(like, like, like, like, like, like, like, like, like);
      }
    }
    if (query.category) {
      where.push('c.slug = ?');
      params.push(query.category);
    }
    if (query.brand) {
      const slugs = query.brand.split(',').filter(Boolean).slice(0, 20);
      if (slugs.length) {
        where.push(`b.slug IN (${slugs.map(() => '?').join(',')})`);
        params.push(...slugs);
      }
    }
    if (query.ids) {
      const ids = query.ids.split(',').map((v) => toInt(v, 0)).filter((v) => v > 0).slice(0, 100);
      where.push(ids.length ? `p.id IN (${ids.map(() => '?').join(',')})` : '0');
      params.push(...ids);
    }
    if (query.min) {
      where.push('p.price >= ?');
      params.push(toInt(query.min, 0));
    }
    if (query.max) {
      where.push('p.price <= ?');
      params.push(toInt(query.max, Number.MAX_SAFE_INTEGER));
    }
    if (query.featured === '1' || query.featured === 'true') where.push('p.is_featured > 0');
    if (query.inStock === '1' || query.inStock === 'true') where.push('p.stock > 0');
    if (query.badge) {
      where.push('p.badge = ?');
      params.push(query.badge);
    }

    const limit = Math.min(Math.max(toInt(query.limit, 12), 1), 100);
    const page = Math.max(toInt(query.page, 1), 1);
    const order = SORTS[query.sort ?? ''] ?? (admin ? 'p.id DESC' : SORTS.popular);
    const whereSql = where.length ? `WHERE ${where.join(' AND ')}` : '';
    const fromSql = `FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN brands b ON b.id = p.brand_id ${whereSql}`;

    const [countRow, rows, priceRow] = await Promise.all([
      this.db.first<{ n: number }>(`SELECT COUNT(*) AS n ${fromSql}`, params),
      this.db.all(`${PRODUCT_SELECT} ${whereSql} ORDER BY ${order} LIMIT ? OFFSET ?`, [...params, limit, (page - 1) * limit]),
      this.db.first<{ lo: number; hi: number }>(
        'SELECT MIN(price) AS lo, MAX(price) AS hi FROM products WHERE is_active = 1',
      ),
    ]);
    const total = countRow?.n ?? 0;
    return {
      items: rows.map((r) => mapProduct(r)),
      total,
      page,
      limit,
      pages: Math.max(Math.ceil(total / limit), 1),
      priceRange: { min: priceRow?.lo ?? 0, max: priceRow?.hi ?? 0 },
    };
  }

  async productById(id: number, admin = false) {
    const row = await this.db.first(`${PRODUCT_SELECT} WHERE p.id = ? ${admin ? '' : 'AND p.is_active = 1'}`, [id]);
    if (!row) throw new NotFoundException({ code: 'PRODUCT_NOT_FOUND', message: 'Product not found' });
    return this.withImages(row);
  }

  async productBySlug(slug: string) {
    const row = await this.db.first(`${PRODUCT_SELECT} WHERE p.slug = ? AND p.is_active = 1`, [slug]);
    if (!row) throw new NotFoundException({ code: 'PRODUCT_NOT_FOUND', message: 'Product not found' });
    const product = await this.withImages(row);
    const [related, reviews] = await Promise.all([
      this.db.all(
        `${PRODUCT_SELECT} WHERE p.is_active = 1 AND p.id != ? AND (p.category_id = ? OR p.brand_id = ?)
          ORDER BY (p.category_id = ?) DESC, p.sales_count DESC LIMIT 8`,
        [row.id, row.category_id, row.brand_id, row.category_id],
      ),
      this.reviews(row.id),
    ]);
    return { ...product, related: related.map((r) => mapProduct(r)), reviews };
  }

  async reviews(productId: number) {
    const rows = await this.db.all(
      `SELECT r.id, r.rating, r.comment, r.created_at, u.full_name
         FROM reviews r JOIN users u ON u.id = r.user_id
        WHERE r.product_id = ? ORDER BY r.created_at DESC LIMIT 50`,
      [productId],
    );
    return rows.map((r) => ({
      id: r.id,
      rating: r.rating,
      comment: r.comment,
      createdAt: r.created_at,
      author: shortName(r.full_name),
    }));
  }

  async addReview(productId: number, userId: number, rating: number, comment?: string) {
    const product = await this.db.first<{ rating: number; review_count: number }>(
      'SELECT rating, review_count FROM products WHERE id = ? AND is_active = 1',
      [productId],
    );
    if (!product) throw new NotFoundException({ code: 'PRODUCT_NOT_FOUND', message: 'Product not found' });
    const previous = await this.db.first<{ rating: number }>(
      'SELECT rating FROM reviews WHERE product_id = ? AND user_id = ?',
      [productId, userId],
    );
    // Keep the aggregate in sync incrementally (seeded ratings have no individual review rows).
    let sum = product.rating * product.review_count;
    let count = product.review_count;
    if (previous) sum -= previous.rating;
    else count += 1;
    sum += rating;
    await this.db.batch([
      this.db.prepare(
        `INSERT INTO reviews (product_id, user_id, rating, comment) VALUES (?, ?, ?, ?)
         ON CONFLICT(product_id, user_id) DO UPDATE SET rating = excluded.rating, comment = excluded.comment, created_at = datetime('now')`,
        [productId, userId, rating, comment ?? null],
      ),
      this.db.prepare('UPDATE products SET rating = ?, review_count = ? WHERE id = ?', [count ? sum / count : 0, count, productId]),
    ]);
    return this.reviews(productId);
  }

  async suggest(q: string) {
    if (!q.trim()) return { products: [], categories: [], brands: [] };
    const like = `%${likeEscape(q.trim())}%`;
    const [products, categories, brands] = await Promise.all([
      this.products({ q, limit: '6' }),
      this.db.all(
        `SELECT * FROM categories WHERE is_active = 1 AND (name_fr LIKE ? ESCAPE '\\' OR name_en LIKE ? ESCAPE '\\' OR name_ar LIKE ? ESCAPE '\\') LIMIT 4`,
        [like, like, like],
      ),
      this.db.all(`SELECT * FROM brands WHERE is_active = 1 AND name LIKE ? ESCAPE '\\' LIMIT 4`, [like]),
    ]);
    return { products: products.items, categories: categories.map(mapCategory), brands: brands.map(mapBrand) };
  }

  private async withImages(row: Record<string, any>) {
    const images = await this.db.all<{ image_key: string }>(
      'SELECT image_key FROM product_images WHERE product_id = ? ORDER BY sort_order, id',
      [row.id],
    );
    return mapProduct(row, images.map((i) => i.image_key));
  }
}

function shortName(full: string): string {
  const parts = (full ?? '').trim().split(/\s+/);
  if (parts.length < 2) return parts[0] ?? '';
  return `${parts[0]} ${parts[parts.length - 1][0]}.`;
}
