import { NestFactory } from '@nestjs/core';
import type { NestExpressApplication } from '@nestjs/platform-express';
import { env } from 'cloudflare:workers';
import { AppModule } from './app.module.js';
import { HttpErrorFilter } from './common/http-error.filter.js';

export const PORT = 8080;

export async function bootstrap(): Promise<void> {
  const app = await NestFactory.create<NestExpressApplication>(AppModule, {
    logger: ['error', 'warn'],
    bodyParser: false,
    // Keeps req.rawBody: the WhatsApp webhook signature is computed on the exact bytes Meta sent.
    rawBody: true,
  });
  app.useBodyParser('json', { limit: '2mb' });
  app.setGlobalPrefix('api', { exclude: ['sitemap.xml'] });
  app.enableCors({ origin: env.CORS_ORIGIN === '*' ? true : env.CORS_ORIGIN.split(','), credentials: true });
  app.useGlobalFilters(new HttpErrorFilter());
  app.disable('x-powered-by');
  await app.listen(PORT);
}
