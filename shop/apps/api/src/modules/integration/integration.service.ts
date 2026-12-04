import { Injectable } from '@nestjs/common';
import { DbService } from '../../common/db.service.js';
import { OrdersService, mapOrder } from '../orders/orders.service.js';
import type { StockDto } from './integration.schemas.js';

/**
 * Data exchanged with the H Dental POS:
 * - the POS pulls new / updated orders (cursor on updated_at),
 * - pushes order status changes back,
 * - pushes stock levels and prices by SKU (the POS is the stock master).
 * New orders are also pushed to the POS webhook when POS_WEBHOOK_URL is set.
 */
@Injectable()
export class IntegrationService {
  constructor(private readonly db: DbService, private readonly orders: OrdersService) {}

  async ordersSince(updatedSince: string | undefined, limit: number) {
    const since = updatedSince && /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/.test(updatedSince) ? updatedSince.replace('T', ' ') : '1970-01-01 00:00:00';
    const rows = await this.db.all(
      `SELECT * FROM orders WHERE updated_at >= ? ORDER BY updated_at ASC, id ASC LIMIT ?`,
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
    return this.db.all(
      `SELECT sku, name_fr AS name, price, stock, is_active AS active, updated_at FROM products ORDER BY sku`,
    );
  }
}
