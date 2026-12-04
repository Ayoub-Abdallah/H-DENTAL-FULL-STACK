import { Body, Controller, Get, Param, ParseIntPipe, Post, Query, UseGuards } from '@nestjs/common';
import { z } from 'zod';
import { AuthGuard, CurrentUser } from '../../common/auth/guards.js';
import type { AuthUser } from '../../common/auth/jwt.service.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { CatalogService, type ProductQuery } from './catalog.service.js';

const reviewSchema = z.object({
  rating: z.coerce.number().int().min(1).max(5),
  comment: z.string().trim().max(2000).optional(),
});

@Controller()
export class CatalogController {
  constructor(private readonly catalog: CatalogService) {}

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
  products(@Query() query: ProductQuery) {
    return this.catalog.products(query);
  }

  @Get('products/:slug')
  product(@Param('slug') slug: string) {
    return this.catalog.productBySlug(slug);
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
  suggest(@Query('q') q = '') {
    return this.catalog.suggest(String(q).slice(0, 100));
  }
}
