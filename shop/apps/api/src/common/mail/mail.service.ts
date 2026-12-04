import { Injectable, Logger } from '@nestjs/common';
import { env, waitUntil } from 'cloudflare:workers';

export interface MailMessage {
  to: string;
  subject: string;
  html: string;
  text: string;
  replyTo?: string;
}

export type MailProvider = 'cloudflare' | 'resend' | 'brevo' | 'console';

export class MailError extends Error {}

/** "Name <a@b.c>" or "a@b.c" -> { name, email } */
export function parseAddress(value: string): { name: string; email: string } {
  const m = value.trim().match(/^(.*)<([^>]+)>$/);
  if (m) return { name: m[1].trim().replace(/^"|"$/g, ''), email: m[2].trim() };
  return { name: '', email: value.trim() };
}

/**
 * Sends transactional e-mail through whichever provider is configured:
 *  - Cloudflare Email Service: `send_email` binding named EMAIL (domain onboarded in Cloudflare)
 *  - Resend: RESEND_API_KEY secret
 *  - Brevo: BREVO_API_KEY secret
 *  - console: logs the message instead of sending it (local development)
 * MAIL_FROM must be set for every real provider.
 */
@Injectable()
export class MailService {
  private readonly logger = new Logger('Mail');

  get provider(): MailProvider | null {
    const forced = (env.MAIL_PROVIDER ?? '').trim().toLowerCase();
    if (forced === 'console') return 'console';
    if (forced === 'cloudflare') return env.EMAIL ? 'cloudflare' : null;
    if (forced === 'resend') return env.RESEND_API_KEY ? 'resend' : null;
    if (forced === 'brevo') return env.BREVO_API_KEY ? 'brevo' : null;
    if (env.RESEND_API_KEY) return 'resend';
    if (env.BREVO_API_KEY) return 'brevo';
    if (env.EMAIL) return 'cloudflare';
    return null;
  }

  /** True when e-mails can actually leave (or be logged, in development). */
  get available(): boolean {
    const p = this.provider;
    return p === 'console' || (p !== null && !!env.MAIL_FROM);
  }

  async send(msg: MailMessage): Promise<void> {
    const provider = this.provider;
    if (provider === 'console') {
      this.logger.warn(`[console mail] to=${msg.to} subject="${msg.subject}"\n${msg.text}`);
      return;
    }
    if (!provider || !env.MAIL_FROM) throw new MailError('E-mail is not configured (MAIL_FROM and a provider are required)');
    const from = parseAddress(env.MAIL_FROM);

    if (provider === 'cloudflare') {
      try {
        await env.EMAIL!.send({
          from: from.name ? { name: from.name, email: from.email } : from.email,
          to: msg.to,
          subject: msg.subject,
          html: msg.html,
          text: msg.text,
          ...(msg.replyTo ? { replyTo: msg.replyTo } : {}),
        });
      } catch (err: any) {
        throw new MailError(`Cloudflare Email Service: ${err?.code ?? ''} ${err?.message ?? err}`);
      }
      return;
    }

    const res =
      provider === 'resend'
        ? await fetch('https://api.resend.com/emails', {
            method: 'POST',
            headers: { Authorization: `Bearer ${env.RESEND_API_KEY}`, 'Content-Type': 'application/json' },
            body: JSON.stringify({
              from: env.MAIL_FROM,
              to: [msg.to],
              subject: msg.subject,
              html: msg.html,
              text: msg.text,
              ...(msg.replyTo ? { reply_to: msg.replyTo } : {}),
            }),
          })
        : await fetch('https://api.brevo.com/v3/smtp/email', {
            method: 'POST',
            headers: { 'api-key': env.BREVO_API_KEY!, 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
              sender: { email: from.email, ...(from.name ? { name: from.name } : {}) },
              to: [{ email: msg.to }],
              subject: msg.subject,
              htmlContent: msg.html,
              textContent: msg.text,
              ...(msg.replyTo ? { replyTo: { email: msg.replyTo } } : {}),
            }),
          });
    if (!res.ok) {
      const body = await res.text().catch(() => '');
      throw new MailError(`${provider} ${res.status}: ${body.slice(0, 300)}`);
    }
  }

  /** Sends after the response has gone out. Failures are logged, never surfaced to the shopper. */
  sendLater(msg: MailMessage): void {
    if (!this.available) return;
    waitUntil(this.send(msg).catch((err) => this.logger.error(`Failed to send "${msg.subject}" to ${msg.to}: ${err}`)));
  }
}
