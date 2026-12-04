import { Body, Controller, Get, HttpCode, Param, Post, Query, Req, UseGuards } from '@nestjs/common';
import type { Request } from 'express';
import { env } from 'cloudflare:workers';
import { NotifierService } from '../../common/mail/notifier.service.js';
import { siteUrl } from '../../common/request.js';
import { toInt } from '../../common/util.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { IntegrationService } from './integration.service.js';
import { PosKeyGuard } from './pos-key.guard.js';
import { statusSchema, stockSchema, type StatusDto, type StockDto } from './integration.schemas.js';

/** API used by the H Dental POS (server to server, bearer key). */
@Controller('integration')
@UseGuards(PosKeyGuard)
export class IntegrationController {
  constructor(private readonly integration: IntegrationService, private readonly notifier: NotifierService) {}

  @Get('ping')
  ping() {
    return { ok: true, app: env.APP_NAME || 'H Dental Products', time: new Date().toISOString() };
  }

  @Get('orders')
  orders(@Query('updated_since') updatedSince?: string, @Query('limit') limit?: string) {
    return this.integration.ordersSince(updatedSince, toInt(limit, 100));
  }

  @Post('orders/:number/status')
  @HttpCode(200)
  async status(@Param('number') number: string, @Body(new ZodPipe(statusSchema)) dto: StatusDto, @Req() req: Request) {
    const order = await this.integration.setStatus(number.trim().toUpperCase(), dto.status, dto.note);
    if (dto.notify) {
      await this.notifier.orderStatusChanged(order, dto.note, siteUrl(req)).catch((err) => console.error('Status e-mail failed', err));
    }
    return order;
  }

  @Post('stock')
  @HttpCode(200)
  stock(@Body(new ZodPipe(stockSchema)) dto: StockDto) {
    return this.integration.updateStock(dto);
  }

  @Get('products')
  products() {
    return this.integration.products();
  }
}
