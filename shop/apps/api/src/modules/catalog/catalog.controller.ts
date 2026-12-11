import { Body, Controller, Get, Param, ParseIntPipe, Post, Query, UseGuards } from '@nestjs/common';
import { z } from 'zod';
import { AuthGuard, CurrentUser } from '../../common/auth/guards.js';
import type { AuthUser } from '../../common/auth/jwt.service.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { withoutPrice } from '../../common/mappers.js';
import { SettingsService } from '../../common/settings.service.js';
import { CatalogService, type ProductQuery } from './catalog.service.js';

const reviewSchema = z.object({
  rating: z.coerce.number().int().min(1).max(5),
  comment: z.string().trim().max(2000).optional(),
});

@Controller()
export class CatalogController {
  constructor(
    private readonly catalog: CatalogService,
    private readonly settings: SettingsService,
  ) {}

  @Get('categories')
  categories() {
    return this.catalog.categories();
  }

  @Get('categories/:slug')
  category(@Param('slug') slug: string) {
    return this.catalog.category(slug);
  }

  @Get('brands')
  brands() {
    return this.catalog.brands();
  }

  @Get('products')
  async products(@Query() query: ProductQuery) {
    if (await this.settings.showPrices()) return this.catalog.products(query);

    // Prices hidden: no price, and no sorting or filtering that would reveal them.
    const sort = query.sort === 'price_asc' || query.sort === 'price_desc' ? undefined : query.sort;
    const list = await this.catalog.products({ ...query, sort, min: undefined, max: undefined });
    return { ...list, items: list.items.map(withoutPrice), priceRange: { min: 0, max: 0 } };
  }

  @Get('products/:slug')
  async product(@Param('slug') slug: string) {
    const product = await this.catalog.productBySlug(slug);
    if (await this.settings.showPrices()) return product;
    return { ...withoutPrice(product), related: product.related.map(withoutPrice) };
  }

  @Post('products/:id/reviews')
  @UseGuards(AuthGuard)
  review(
    @Param('id', ParseIntPipe) id: number,
    @CurrentUser() user: AuthUser,
    @Body(new ZodPipe(reviewSchema)) dto: z.infer<typeof reviewSchema>,
  ) {
    return this.catalog.addReview(id, user.id, dto.rating, dto.comment);
  }

  @Get('search/suggest')
  async suggest(@Query('q') q = '') {
    const result = await this.catalog.suggest(String(q).slice(0, 100));
    if (await this.settings.showPrices()) return result;
    return { ...result, products: result.products.map(withoutPrice) };
  }
}
