import type { Request } from 'express';
import { env } from 'cloudflare:workers';

/** Client IP as seen by Cloudflare. */
export function clientIp(req: Request): string {
  return String(req.headers['cf-connecting-ip'] ?? req.headers['x-forwarded-for'] ?? 'unknown').split(',')[0].trim();
}

/** Public base URL of the shop for links in e-mails: APP_URL when set, otherwise the browser's origin. */
export function siteUrl(req: Request): string {
  const fromEnv = (env.APP_URL ?? '').trim();
  if (fromEnv) return fromEnv.replace(/\/+$/, '');
  const origin = String(req.headers.origin ?? '');
  if (/^https?:\/\/[^/]+$/.test(origin)) return origin;
  return `https://${req.headers.host ?? 'localhost'}`;
}
