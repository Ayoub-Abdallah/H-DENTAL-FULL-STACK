import { Controller, Delete, Get, HttpCode, Param, ParseIntPipe, Put, UseGuards } from '@nestjs/common';
import { AuthGuard, CurrentUser } from '../../common/auth/guards.js';
import type { AuthUser } from '../../common/auth/jwt.service.js';
import { DbService } from '../../common/db.service.js';
import { mapProduct, withoutOrderPrices, withoutPrice } from '../../common/mappers.js';
import { SettingsService } from '../../common/settings.service.js';
import { PRODUCT_SELECT } from '../catalog/catalog.service.js';
import { OrdersService } from '../orders/orders.service.js';

@Controller('me')
@UseGuards(AuthGuard)
export class AccountController {
  constructor(
    private readonly orders: OrdersService,
    private readonly db: DbService,
    private readonly settings: SettingsService,
  ) {}

  @Get('orders')
  async myOrders(@CurrentUser() user: AuthUser) {
    const orders = await this.orders.forUser(user.id);
    if (await this.settings.showPrices()) return orders;
    return (orders as Record<string, any>[]).map(withoutOrderPrices);
  }

  @Get('orders/:number')
  async myOrder(@CurrentUser() user: AuthUser, @Param('number') number: string) {
    const order = await this.orders.byNumber(number, { userId: user.id });
    return (await this.settings.showPrices()) ? order : withoutOrderPrices(order);
  }

  @Get('wishlist')
  async wishlist(@CurrentUser() user: AuthUser) {
    const rows = await this.db.all(
      `${PRODUCT_SELECT} JOIN wishlist w ON w.product_id = p.id WHERE w.user_id = ? AND p.is_active = 1 ORDER BY w.created_at DESC`,
      [user.id],
    );
    const products = rows.map((r) => mapProduct(r));
    return (await this.settings.showPrices()) ? products : products.map(withoutPrice);
  }

  @Put('wishlist/:productId')
  @HttpCode(204)
  async add(@CurrentUser() user: AuthUser, @Param('productId', ParseIntPipe) productId: number) {
    await this.db.run('INSERT OR IGNORE INTO wishlist (user_id, product_id) SELECT ?, id FROM products WHERE id = ?', [
      user.id,
      productId,
    ]);
  }

  @Delete('wishlist/:productId')
  @HttpCode(204)
  async remove(@CurrentUser() user: AuthUser, @Param('productId', ParseIntPipe) productId: number) {
    await this.db.run('DELETE FROM wishlist WHERE user_id = ? AND product_id = ?', [user.id, productId]);
  }
}
