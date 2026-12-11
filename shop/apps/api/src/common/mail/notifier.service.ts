import { Injectable } from '@nestjs/common';
import { env } from 'cloudflare:workers';
import { SettingsService } from '../settings.service.js';
import { withoutOrderPrices } from '../mappers.js';
import type { Locale } from '../util.js';
import { MailService } from './mail.service.js';
import {
  adminContactEmail,
  adminNewOrderEmail,
  orderConfirmationEmail,
  orderStatusEmail,
  passwordChangedEmail,
  type BrandInfo,
  type Rendered,
} from './templates.js';

type Order = Parameters<typeof orderConfirmationEmail>[2] & { id: number; locale: string };

/** Business e-mails. Everything here is fire-and-forget: a mail outage never blocks an order or a login. */
@Injectable()
export class NotifierService {
  constructor(private readonly mail: MailService, private readonly settings: SettingsService) {}

  async brand(siteUrl: string): Promise<BrandInfo & { notify: string; bankDetails: string }> {
    const s = await this.settings.all();
    return {
      appName: env.APP_NAME || 'H Dental Products',
      siteUrl,
      contactEmail: s.contact_email || undefined,
      contactPhone: s.contact_phone || undefined,
      notify: (s.notification_email || s.contact_email || '').trim(),
      bankDetails: s.bank_details ?? '',
    };
  }

  private queue(to: string | null | undefined, r: Rendered, replyTo?: string) {
    if (!to) return;
    this.mail.sendLater({ to, subject: r.subject, html: r.html, text: r.text, replyTo });
  }

  async orderPlaced(order: Order, siteUrl: string) {
    if (!this.mail.available) return;
    const b = await this.brand(siteUrl);
    const locale = (order.locale as Locale) ?? 'fr';
    const forCustomer = (await this.settings.showPrices()) ? order : withoutOrderPrices(order);
    this.queue(order.customer.email, orderConfirmationEmail(locale, b, forCustomer, b.bankDetails), b.contactEmail);
    this.queue(b.notify, adminNewOrderEmail(b, order, `${siteUrl}/admin/commandes/${order.id}`), order.customer.email ?? undefined);
  }

  async orderStatusChanged(order: Order, note: string | undefined, siteUrl: string) {
    if (!this.mail.available || !order.customer.email) return;
    const b = await this.brand(siteUrl);
    const forCustomer = (await this.settings.showPrices()) ? order : withoutOrderPrices(order);
    this.queue(order.customer.email, orderStatusEmail((order.locale as Locale) ?? 'fr', b, forCustomer, note), b.contactEmail);
  }

  async contactMessage(m: { name: string; email: string; phone?: string; subject?: string; message: string }, siteUrl: string) {
    if (!this.mail.available) return;
    const b = await this.brand(siteUrl);
    this.queue(b.notify, adminContactEmail(b, m, `${siteUrl}/admin/messages`), m.email);
  }

  async passwordChanged(to: string, name: string, locale: Locale, siteUrl: string) {
    if (!this.mail.available) return;
    const b = await this.brand(siteUrl);
    this.queue(to, passwordChangedEmail(locale, b, name), b.contactEmail);
  }
}
