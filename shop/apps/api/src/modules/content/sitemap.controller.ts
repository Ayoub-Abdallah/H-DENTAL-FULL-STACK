import { Controller, Get, Header, Req } from '@nestjs/common';
import type { Request } from 'express';
import { DbService } from '../../common/db.service.js';
import { siteUrl } from '../../common/request.js';

const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');

/** /sitemap.xml for search engines: static pages, active categories and products. */
@Controller()
export class SitemapController {
  constructor(private readonly db: DbService) {}

  @Get('sitemap.xml')
  @Header('Content-Type', 'application/xml; charset=utf-8')
  @Header('Cache-Control', 'public, max-age=3600')
  async sitemap(@Req() req: Request) {
    const base = siteUrl(req);
    const [categories, products] = await Promise.all([
      this.db.all<{ slug: string }>('SELECT slug FROM categories WHERE is_active = 1 ORDER BY sort_order'),
      this.db.all<{ slug: string; updated_at: string }>('SELECT slug, updated_at FROM products WHERE is_active = 1 ORDER BY id'),
    ]);
    const url = (path: string, lastmod?: string) =>
      `<url><loc>${esc(base + path)}</loc>${lastmod ? `<lastmod>${lastmod.slice(0, 10)}</lastmod>` : ''}</url>`;
    const urls = [
      ...['/', '/produits', '/categories', '/marques', '/a-propos', '/contact', '/suivi'].map((p) => url(p)),
      ...categories.map((c) => url(`/categories/${c.slug}`)),
      ...products.map((p) => url(`/produit/${p.slug}`, p.updated_at)),
    ];
    return `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${urls.join('\n')}\n</urlset>\n`;
  }
}
