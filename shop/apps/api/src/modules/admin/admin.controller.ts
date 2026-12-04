import {
  BadRequestException,
  Body,
  Controller,
  Delete,
  Get,
  HttpCode,
  Param,
  ParseIntPipe,
  Patch,
  Post,
  Put,
  Query,
  Req,
  UseGuards,
} from '@nestjs/common';
import type { Request } from 'express';
import { AdminGuard, CurrentUser } from '../../common/auth/guards.js';
import type { AuthUser } from '../../common/auth/jwt.service.js';
import { DbService } from '../../common/db.service.js';
import { MailService } from '../../common/mail/mail.service.js';
import { NotifierService } from '../../common/mail/notifier.service.js';
import { siteUrl } from '../../common/request.js';
import { SettingsService } from '../../common/settings.service.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { CatalogService, type ProductQuery } from '../catalog/catalog.service.js';
import { MAX_UPLOAD_BYTES, MediaService } from '../media/media.service.js';
import { OrdersService } from '../orders/orders.service.js';
import {
  brandSchema,
  categorySchema,
  customerPatchSchema,
  productSchema,
  settingsSchema,
  statusSchema,
  type BrandInput,
  type CategoryInput,
  type ProductInput,
} from './admin.schemas.js';
import { AdminService } from './admin.service.js';
import { PosWebhookService } from '../../common/pos-webhook.service.js';

@Controller('admin')
@UseGuards(AdminGuard)
export class AdminController {
  constructor(
    private readonly admin: AdminService,
    private readonly catalog: CatalogService,
    private readonly orders: OrdersService,
    private readonly media: MediaService,
    private readonly settings: SettingsService,
    private readonly db: DbService,
    private readonly notifier: NotifierService,
    private readonly mail: MailService,
    private readonly posWebhook: PosWebhookService,
  ) {}

  @Get('stats')
  stats() {
    return this.admin.stats();
  }

  // Products
  @Get('products')
  products(@Query() query: ProductQuery) {
    return this.catalog.products({ limit: '20', ...query }, true);
  }

  @Get('products/:id')
  product(@Param('id', ParseIntPipe) id: number) {
    return this.catalog.productById(id, true);
  }

  @Post('products')
  createProduct(@Body(new ZodPipe(productSchema)) dto: ProductInput) {
    return this.admin.createProduct(dto);
  }

  @Put('products/:id')
  updateProduct(@Param('id', ParseIntPipe) id: number, @Body(new ZodPipe(productSchema)) dto: ProductInput) {
    return this.admin.updateProduct(id, dto);
  }

  @Delete('products/:id')
  deleteProduct(@Param('id', ParseIntPipe) id: number) {
    return this.admin.deleteProduct(id);
  }

  // Categories
  @Get('categories')
  categories() {
    return this.catalog.categories(true);
  }

  @Post('categories')
  createCategory(@Body(new ZodPipe(categorySchema)) dto: CategoryInput) {
    return this.admin.saveCategory(dto);
  }

  @Put('categories/:id')
  updateCategory(@Param('id', ParseIntPipe) id: number, @Body(new ZodPipe(categorySchema)) dto: CategoryInput) {
    return this.admin.saveCategory(dto, id);
  }

  @Delete('categories/:id')
  deleteCategory(@Param('id', ParseIntPipe) id: number) {
    return this.admin.deleteCategory(id);
  }

  // Brands
  @Get('brands')
  brands() {
    return this.catalog.brands(true);
  }

  @Post('brands')
  createBrand(@Body(new ZodPipe(brandSchema)) dto: BrandInput) {
    return this.admin.saveBrand(dto);
  }

  @Put('brands/:id')
  updateBrand(@Param('id', ParseIntPipe) id: number, @Body(new ZodPipe(brandSchema)) dto: BrandInput) {
    return this.admin.saveBrand(dto, id);
  }

  @Delete('brands/:id')
  deleteBrand(@Param('id', ParseIntPipe) id: number) {
    return this.admin.deleteBrand(id);
  }

  // Uploads: raw image body, e.g. fetch('/api/admin/uploads?folder=products', { method: 'POST', body: file })
  @Post('uploads')
  async upload(@Req() req: Request, @Query('folder') folder = 'uploads') {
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
    const key = await this.media.put(folder, contentType, body);
    return { key, url: `/api/media/${key}` };
  }

  // Orders
  @Get('orders')
  listOrders(@Query() query: { status?: string; q?: string; page?: string; limit?: string }) {
    return this.admin.orders(query);
  }

  @Get('orders/:id')
  order(@Param('id', ParseIntPipe) id: number) {
    return this.orders.byId(id);
  }

  @Patch('orders/:id/status')
  async setStatus(
    @Param('id', ParseIntPipe) id: number,
    @Body(new ZodPipe(statusSchema)) dto: { status: any; note?: string; notify?: boolean },
    @Req() req: Request,
  ) {
    const before = await this.orders.byId(id);
    const order = await this.orders.setStatus(id, dto.status, dto.note);
    if (order.status !== before.status) this.posWebhook.notify('order.updated', order);
    // Tell the customer when the status moves (or the team adds a note), unless the admin unticked "notify".
    if (dto.notify !== false && (order.status !== before.status || dto.note)) {
      await this.notifier.orderStatusChanged(order, dto.note, siteUrl(req)).catch((err) => console.error('Status e-mail failed', err));
    }
    return order;
  }

  // Customers
  @Get('customers')
  customers(@Query() query: { q?: string; page?: string; limit?: string }) {
    return this.admin.customers(query);
  }

  @Patch('customers/:id')
  patchCustomer(
    @Param('id', ParseIntPipe) id: number,
    @CurrentUser() user: AuthUser,
    @Body(new ZodPipe(customerPatchSchema)) dto: { role?: string; isActive?: boolean },
  ) {
    return this.admin.patchCustomer(id, user.id, dto);
  }

  // Messages
  @Get('messages')
  messages() {
    return this.admin.messages();
  }

  @Patch('messages/:id/read')
  @HttpCode(204)
  async readMessage(@Param('id', ParseIntPipe) id: number) {
    await this.db.run('UPDATE messages SET is_read = 1 WHERE id = ?', [id]);
  }

  @Delete('messages/:id')
  @HttpCode(204)
  async deleteMessage(@Param('id', ParseIntPipe) id: number) {
    await this.db.run('DELETE FROM messages WHERE id = ?', [id]);
  }

  // E-mail: which provider is active, and a test send from the settings page.
  @Get('mail/status')
  mailStatus() {
    return { provider: this.mail.provider, available: this.mail.available };
  }

  @Post('mail/test')
  @HttpCode(200)
  async mailTest(@CurrentUser() user: AuthUser, @Req() req: Request) {
    const b = await this.notifier.brand(siteUrl(req));
    const to = b.notify || user.email;
    try {
      await this.mail.send({
        to,
        subject: `Test e-mail · ${b.appName}`,
        text: `Les e-mails de ${b.appName} fonctionnent.`,
        html: `<p style="font-family:Arial,sans-serif">Les e-mails de <b>${b.appName}</b> fonctionnent. ✅</p>`,
      });
    } catch (err) {
      throw new BadRequestException({ code: 'EMAIL_FAILED', message: String(err instanceof Error ? err.message : err) });
    }
    return { ok: true, to, provider: this.mail.provider };
  }

  // Settings
  @Get('settings')
  getSettings() {
    return this.settings.all();
  }

  @Put('settings')
  async putSettings(@Body(new ZodPipe(settingsSchema)) dto: Record<string, string>) {
    await this.settings.update(dto);
    return this.settings.all();
  }
}
