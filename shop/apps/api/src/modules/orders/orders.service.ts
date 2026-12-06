import { BadRequestException, ConflictException, Injectable, NotFoundException } from '@nestjs/common';
import { DbService } from '../../common/db.service.js';
import { SettingsService } from '../../common/settings.service.js';
import { mediaUrl } from '../../common/mappers.js';
import { orderNumber } from '../../common/util.js';
import type { CheckoutDto, QuoteDto } from './orders.schemas.js';

export const ORDER_STATUSES = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'] as const;
export type OrderStatus = (typeof ORDER_STATUSES)[number];

interface ProductRow {
  id: number;
  sku: string;
  slug: string;
  name_fr: string;
  name_ar: string;
  name_en: string;
  price: number;
  stock: number;
  image_key: string | null;
  is_active: number;
}

export function mapOrder(o: Record<string, any>, items: Record<string, any>[] = [], events: Record<string, any>[] = []) {
  return {
    id: o.id,
    number: o.number,
    status: o.status as OrderStatus,
    customer: { fullName: o.customer_name, email: o.email, phone: o.phone, company: o.company },
    shipping: { country: o.country, wilaya: o.wilaya, commune: o.commune, address: o.address },
    paymentMethod: o.payment_method,
    notes: o.notes,
    subtotal: o.subtotal,
    shippingFee: o.shipping_fee,
    total: o.total,
    itemCount: o.item_count ?? items.reduce((s, i) => s + i.quantity, 0),
    userId: o.user_id,
    locale: o.locale,
    source: o.source ?? 'web',
    conversationToken: o.conversation_token ?? null,
    createdAt: o.created_at,
    updatedAt: o.updated_at,
    items: items.map((i) => ({
      id: i.id,
      productId: i.product_id,
      slug: i.slug ?? null,
      sku: i.sku,
      name: i.name,
      image: mediaUrl(i.image_key),
      unitPrice: i.unit_price,
      quantity: i.quantity,
      lineTotal: i.line_total,
    })),
    events: events.map((e) => ({ status: e.status, note: e.note, createdAt: e.created_at })),
  };
}

@Injectable()
export class OrdersService {
  constructor(private readonly db: DbService, private readonly settings: SettingsService) {}

  /** Prices a cart against the live catalog. Never trusts client prices. */
  async quote(dto: QuoteDto) {
    const merged = new Map<number, number>();
    for (const i of dto.items) merged.set(i.productId, (merged.get(i.productId) ?? 0) + i.quantity);
    const ids = [...merged.keys()];
    const rows = await this.db.all<ProductRow>(
      `SELECT id, sku, slug, name_fr, name_ar, name_en, price, stock, image_key, is_active
         FROM products WHERE id IN (${ids.map(() => '?').join(',')})`,
      ids,
    );
    const byId = new Map(rows.map((r) => [r.id, r]));
    const lines = [];
    const issues: { productId: number; code: 'UNAVAILABLE' | 'INSUFFICIENT_STOCK'; available: number }[] = [];
    for (const [productId, quantity] of merged) {
      const p = byId.get(productId);
      if (!p || !p.is_active) {
        issues.push({ productId, code: 'UNAVAILABLE', available: 0 });
        continue;
      }
      if (p.stock < quantity) issues.push({ productId, code: 'INSUFFICIENT_STOCK', available: p.stock });
      lines.push({
        productId,
        sku: p.sku,
        slug: p.slug,
        name: { fr: p.name_fr, ar: p.name_ar, en: p.name_en },
        image: mediaUrl(p.image_key),
        imageKey: p.image_key,
        unitPrice: p.price,
        quantity,
        stock: p.stock,
        lineTotal: p.price * quantity,
      });
    }
    const subtotal = lines.reduce((s, l) => s + l.lineTotal, 0);
    const shippingFee = await this.shippingFee(subtotal, dto.country);
    return { lines, issues, subtotal, shippingFee, total: subtotal + shippingFee };
  }

  async shippingFee(subtotal: number, country = 'DZ'): Promise<number> {
    if (subtotal === 0) return 0;
    if (country !== 'DZ') return this.settings.number('international_shipping_fee', 6500);
    const threshold = await this.settings.number('free_shipping_threshold', 0);
    if (threshold > 0 && subtotal >= threshold) return 0;
    return this.settings.number('shipping_fee', 0);
  }

  async create(dto: CheckoutDto, userId?: number) {
    // Order numbers are random per day; on the rare collision, try again with a new one.
    for (let attempt = 0; ; attempt++) {
      try {
        return await this.createOnce(dto, userId);
      } catch (err) {
        if (attempt < 3 && String(err).includes('UNIQUE constraint failed: orders.number')) continue;
        throw err;
      }
    }
  }

  private async createOnce(dto: CheckoutDto, userId?: number) {
    const quote = await this.quote({ items: dto.items, country: dto.shipping.country });
    if (quote.issues.length) {
      throw new ConflictException({ code: 'CART_INVALID', message: 'Some items are unavailable', fields: { issues: quote.issues } as any });
    }
    if (!quote.lines.length) throw new BadRequestException({ code: 'CART_EMPTY', message: 'Cart is empty' });

    const number = orderNumber();
    const orderId = `(SELECT id FROM orders WHERE number = '${number}')`; // number is generated server-side, safe to inline
    const statements = [
      this.db.prepare(
        `INSERT INTO orders (number, user_id, customer_name, email, phone, company, country, wilaya, commune, address, notes,
                             payment_method, subtotal, shipping_fee, total, locale)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
        [
          number,
          userId ?? null,
          dto.customer.fullName,
          dto.customer.email || null,
          dto.customer.phone,
          dto.customer.company || null,
          dto.shipping.country,
          dto.shipping.wilaya,
          dto.shipping.commune || null,
          dto.shipping.address,
          dto.notes || null,
          dto.paymentMethod,
          quote.subtotal,
          quote.shippingFee,
          quote.total,
          dto.locale,
        ],
      ),
      ...quote.lines.flatMap((l) => [
        this.db.prepare(
          `INSERT INTO order_items (order_id, product_id, sku, name, image_key, unit_price, quantity, line_total)
           VALUES (${orderId}, ?, ?, ?, ?, ?, ?, ?)`,
          [l.productId, l.sku, l.name[dto.locale] || l.name.fr, l.imageKey, l.unitPrice, l.quantity, l.lineTotal],
        ),
        // CHECK (stock >= 0) aborts the whole batch if a concurrent order took the last units.
        this.db.prepare('UPDATE products SET stock = stock - ?, sales_count = sales_count + ? WHERE id = ?', [
          l.quantity,
          l.quantity,
          l.productId,
        ]),
      ]),
      this.db.prepare(`INSERT INTO order_events (order_id, status, note) VALUES (${orderId}, 'pending', NULL)`),
    ];
    if (userId && dto.saveAddress) {
      statements.push(
        this.db.prepare('UPDATE users SET phone = COALESCE(phone, ?), wilaya = ?, commune = ?, address = ? WHERE id = ?', [
          dto.customer.phone,
          dto.shipping.wilaya,
          dto.shipping.commune || null,
          dto.shipping.address,
          userId,
        ]),
      );
    }
    try {
      await this.db.batch(statements);
    } catch (err) {
      if (String(err).includes('CHECK constraint')) {
        throw new ConflictException({ code: 'CART_INVALID', message: 'Stock changed, please review your cart' });
      }
      throw err;
    }
    return this.byNumber(number);
  }

  async byNumber(number: string, opts: { userId?: number; phone?: string } = {}) {
    const order = await this.db.first('SELECT * FROM orders WHERE number = ?', [number]);
    if (!order) throw new NotFoundException({ code: 'ORDER_NOT_FOUND', message: 'Order not found' });
    if (opts.userId !== undefined && order.user_id !== opts.userId) {
      throw new NotFoundException({ code: 'ORDER_NOT_FOUND', message: 'Order not found' });
    }
    if (opts.phone !== undefined && normalizePhone(order.phone) !== normalizePhone(opts.phone)) {
      throw new NotFoundException({ code: 'ORDER_NOT_FOUND', message: 'Order not found' });
    }
    return this.load(order);
  }

  async byId(id: number) {
    const order = await this.db.first('SELECT * FROM orders WHERE id = ?', [id]);
    if (!order) throw new NotFoundException({ code: 'ORDER_NOT_FOUND', message: 'Order not found' });
    return this.load(order);
  }

  async forUser(userId: number) {
    const rows = await this.db.all(
      `SELECT o.*, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS item_count
         FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC, o.id DESC`,
      [userId],
    );
    return rows.map((o) => mapOrder(o));
  }

  async setStatus(id: number, status: OrderStatus, note?: string) {
    const order = await this.db.first<{ status: OrderStatus }>('SELECT status FROM orders WHERE id = ?', [id]);
    if (!order) throw new NotFoundException({ code: 'ORDER_NOT_FOUND', message: 'Order not found' });
    if (order.status === status && !note) return this.byId(id);
    const statements = [
      this.db.prepare("UPDATE orders SET status = ?, updated_at = datetime('now') WHERE id = ?", [status, id]),
      this.db.prepare('INSERT INTO order_events (order_id, status, note) VALUES (?, ?, ?)', [id, status, note ?? null]),
    ];
    // Cancelling returns stock; re-opening a cancelled order takes it again.
    if (status === 'cancelled' && order.status !== 'cancelled') {
      statements.push(
        this.db.prepare(
          `UPDATE products SET stock = stock + (SELECT quantity FROM order_items oi WHERE oi.order_id = ? AND oi.product_id = products.id),
                               sales_count = MAX(sales_count - (SELECT quantity FROM order_items oi WHERE oi.order_id = ? AND oi.product_id = products.id), 0)
            WHERE id IN (SELECT product_id FROM order_items WHERE order_id = ?)`,
          [id, id, id],
        ),
      );
    } else if (order.status === 'cancelled' && status !== 'cancelled') {
      statements.push(
        this.db.prepare(
          `UPDATE products SET stock = stock - (SELECT quantity FROM order_items oi WHERE oi.order_id = ? AND oi.product_id = products.id),
                               sales_count = sales_count + (SELECT quantity FROM order_items oi WHERE oi.order_id = ? AND oi.product_id = products.id)
            WHERE id IN (SELECT product_id FROM order_items WHERE order_id = ?)`,
          [id, id, id],
        ),
      );
    }
    try {
      await this.db.batch(statements);
    } catch (err) {
      if (String(err).includes('CHECK constraint')) {
        throw new ConflictException({ code: 'INSUFFICIENT_STOCK', message: 'Not enough stock to re-open this order' });
      }
      throw err;
    }
    return this.byId(id);
  }

  private async load(order: Record<string, any>) {
    const [items, events] = await Promise.all([
      this.db.all(
        `SELECT oi.*, p.slug FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? ORDER BY oi.id`,
        [order.id],
      ),
      this.db.all('SELECT * FROM order_events WHERE order_id = ? ORDER BY created_at, id', [order.id]),
    ]);
    return mapOrder(order, items, events);
  }
}

function normalizePhone(p: string): string {
  const digits = (p ?? '').replace(/\D/g, '');
  return digits.startsWith('213') ? `0${digits.slice(3)}` : digits;
}
