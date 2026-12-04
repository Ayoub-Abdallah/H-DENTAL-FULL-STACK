import { CanActivate, ExecutionContext, Injectable, ServiceUnavailableException, UnauthorizedException } from '@nestjs/common';
import { env } from 'cloudflare:workers';
import type { Request } from 'express';

/** Constant-time comparison so the key cannot be guessed byte by byte. */
export function safeEqual(a: string, b: string): boolean {
  const enc = new TextEncoder();
  const x = enc.encode(a);
  const y = enc.encode(b);
  let diff = x.length ^ y.length;
  for (let i = 0; i < Math.max(x.length, y.length); i++) diff |= (x[i] ?? 0) ^ (y[i] ?? 0);
  return diff === 0;
}

/**
 * Protects the POS integration API. The H Dental POS sends
 * `Authorization: Bearer <POS_API_KEY>` (Worker secret, same value as in the POS settings).
 */
@Injectable()
export class PosKeyGuard implements CanActivate {
  canActivate(ctx: ExecutionContext): boolean {
    const key = (env.POS_API_KEY ?? '').trim();
    if (key.length < 24) {
      throw new ServiceUnavailableException({ code: 'INTEGRATION_DISABLED', message: 'POS integration is not configured' });
    }
    const req = ctx.switchToHttp().getRequest<Request>();
    const header = String(req.headers.authorization ?? '');
    const token = header.startsWith('Bearer ') ? header.slice(7).trim() : '';
    if (!token || !safeEqual(token, key)) {
      throw new UnauthorizedException({ code: 'UNAUTHORIZED', message: 'Invalid integration key' });
    }
    return true;
  }
}
