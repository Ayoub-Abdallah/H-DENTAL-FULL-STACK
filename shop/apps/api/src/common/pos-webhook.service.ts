import { Injectable, Logger } from '@nestjs/common';
import { env, waitUntil } from 'cloudflare:workers';

/**
 * Pushes order events to the H Dental POS (POS_WEBHOOK_URL), signed with
 * HMAC-SHA256 of the body using POS_API_KEY. Fire-and-forget: the POS also
 * pulls orders every minute, so a missed webhook is caught up automatically.
 */
@Injectable()
export class PosWebhookService {
  private readonly logger = new Logger('PosWebhook');

  get enabled(): boolean {
    return Boolean((env.POS_WEBHOOK_URL ?? '').trim()) && (env.POS_API_KEY ?? '').trim().length >= 24;
  }

  notify(event: 'order.created' | 'order.updated', order: Record<string, any>): void {
    if (!this.enabled) return;
    waitUntil(this.send(event, order).catch((err) => this.logger.warn(`POS webhook failed: ${err}`)));
  }

  private async send(event: string, order: Record<string, any>): Promise<void> {
    const body = JSON.stringify({ event, order, sentAt: new Date().toISOString() });
    const signature = await hmacHex((env.POS_API_KEY ?? '').trim(), body);
    const res = await fetch((env.POS_WEBHOOK_URL ?? '').trim(), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-HDental-Signature': `sha256=${signature}` },
      body,
      signal: AbortSignal.timeout(8000),
    });
    if (!res.ok) this.logger.warn(`POS webhook answered ${res.status}`);
  }
}

export async function hmacHex(secret: string, payload: string): Promise<string> {
  const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
  const sig = await crypto.subtle.sign('HMAC', key, new TextEncoder().encode(payload));
  return [...new Uint8Array(sig)].map((b) => b.toString(16).padStart(2, '0')).join('');
}
