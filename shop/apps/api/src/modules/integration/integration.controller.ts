import { BadRequestException, Body, Controller, Delete, Get, HttpCode, Param, Post, Query, Req, UseGuards } from '@nestjs/common';
import type { Request } from 'express';
import { env } from 'cloudflare:workers';
import { NotifierService } from '../../common/mail/notifier.service.js';
import { siteUrl } from '../../common/request.js';
import { toInt } from '../../common/util.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { MAX_UPLOAD_BYTES, MediaService } from '../media/media.service.js';
import { SettingsService } from '../../common/settings.service.js';
import { IntegrationService } from './integration.service.js';
import { PosKeyGuard } from './pos-key.guard.js';
import {
  catalogSchema,
  hideOthersSchema,
  purgeOthersSchema,
  shopSettingsSchema,
  statusSchema,
  stockSchema,
  type CatalogDto,
  type HideOthersDto,
  type PurgeOthersDto,
  type ShopSettingsDto,
  type StatusDto,
  type StockDto,
} from './integration.schemas.js';

/** API used by the H Dental POS (server to server, bearer key). */
@Controller('integration')
@UseGuards(PosKeyGuard)
export class IntegrationController {
  constructor(
    private readonly integration: IntegrationService,
    private readonly notifier: NotifierService,
    private readonly media: MediaService,
    private readonly settings: SettingsService,
  ) {}

  /** Shop settings managed from the POS. */
  @Get('shop-settings')
  async shopSettings() {
    const all = await this.settings.all();
    return {
      show_prices: all.show_prices !== '0',
      contact_phone: all.contact_phone ?? '',
      contact_email: all.contact_email ?? '',
      contact_address: all.contact_address ?? '',
      facebook_url: all.facebook_url ?? '',
      instagram_url: all.instagram_url ?? '',
      youtube_url: all.youtube_url ?? '',
    };
  }

  @Post('shop-settings')
  @HttpCode(200)
  async saveShopSettings(@Body(new ZodPipe(shopSettingsSchema)) dto: ShopSettingsDto) {
    const values: Record<string, string> = {};
    for (const [key, value] of Object.entries(dto)) {
      if (value === undefined) continue;
      values[key] = typeof value === 'boolean' ? (value ? '1' : '0') : value;
    }
    if (Object.keys(values).length) await this.settings.update(values);
    return this.shopSettings();
  }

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

  /** Deletes an order (test orders): its stock comes back unless it was cancelled already. */
  @Delete('orders/:number')
  deleteOrder(@Param('number') number: string) {
    return this.integration.deleteOrder(number.trim().toUpperCase());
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

  /** Catalogue published from the POS: categories, brands and products (max 100 per call). */
  @Post('catalog')
  @HttpCode(200)
  catalog(@Body(new ZodPipe(catalogSchema)) dto: CatalogDto) {
    return this.integration.publishCatalog(dto);
  }

  /** Hides the products the POS did not publish (demo catalogue, old items). */
  @Post('catalog/hide-others')
  @HttpCode(200)
  hideOthers(@Body(new ZodPipe(hideOthersSchema)) dto: HideOthersDto) {
    return this.integration.hideOthers(dto);
  }

  /** Deletes for good the products the POS does not manage (demo catalogue), with their photos. */
  @Post('catalog/purge-others')
  @HttpCode(200)
  purgeOthers(@Body(new ZodPipe(purgeOthersSchema)) dto: PurgeOthersDto) {
    return this.integration.purgeOthers(dto, (key) => this.media.delete(key));
  }

  /** Product photo sent by the POS as the raw request body; returns the R2 key to use in `images`. */
  @Post('uploads')
  async upload(@Req() req: Request) {
    const contentType = String(req.headers['content-type'] ?? '').split(';')[0].trim();
    const chunks: Uint8Array[] = [];
    let size = 0;
    for await (const chunk of req as AsyncIterable<Uint8Array>) {
      size += chunk.byteLength;
      if (size > MAX_UPLOAD_BYTES) throw new BadRequestException({ code: 'FILE_TOO_LARGE', message: 'Max 8 MB' });
      chunks.push(chunk);
    }
    const body = new Uint8Array(size);
    let offset = 0;
    for (const c of chunks) {
      body.set(c, offset);
      offset += c.byteLength;
    }
    const key = await this.media.put('products', contentType, body);
    return { key, url: `/api/media/${key}` };
  }
}
