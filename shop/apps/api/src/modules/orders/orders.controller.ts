import { Body, Controller, Get, HttpCode, Param, Post, Query, Req, UseGuards } from '@nestjs/common';
import type { Request } from 'express';
import { NotifierService } from '../../common/mail/notifier.service.js';
import { siteUrl } from '../../common/request.js';
import { CurrentUser, OptionalAuthGuard } from '../../common/auth/guards.js';
import type { AuthUser } from '../../common/auth/jwt.service.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { OrdersService } from './orders.service.js';
import { PosWebhookService } from '../../common/pos-webhook.service.js';
import { checkoutSchema, quoteSchema, type CheckoutDto, type QuoteDto } from './orders.schemas.js';

@Controller()
export class OrdersController {
  constructor(
    private readonly orders: OrdersService,
    private readonly notifier: NotifierService,
    private readonly posWebhook: PosWebhookService,
  ) {}

  @Post('cart/quote')
  @HttpCode(200)
  quote(@Body(new ZodPipe(quoteSchema)) dto: QuoteDto) {
    return this.orders.quote(dto);
  }

  @Post('orders')
  @UseGuards(OptionalAuthGuard)
  async create(@Body(new ZodPipe(checkoutSchema)) dto: CheckoutDto, @Req() req: Request, @CurrentUser() user?: AuthUser) {
    const order = await this.orders.create(dto, user?.id);
    this.posWebhook.notify('order.created', order);
    await this.notifier.orderPlaced(order, siteUrl(req)).catch((err) => console.error('Order e-mails failed', err));
    return order;
  }

  /** Guest order tracking: order number + the phone used at checkout. */
  @Get('orders/track/:number')
  track(@Param('number') number: string, @Query('phone') phone = '') {
    return this.orders.byNumber(number.trim().toUpperCase(), { phone: String(phone) });
  }
}
