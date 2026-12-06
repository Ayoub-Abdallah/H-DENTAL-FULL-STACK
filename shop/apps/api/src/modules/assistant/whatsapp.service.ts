import { BadRequestException, Injectable, Logger } from '@nestjs/common';
import { env } from 'cloudflare:workers';
import { DbService } from '../../common/db.service.js';
import { safeEqual } from '../integration/pos-key.guard.js';
import { hmacHex } from '../../common/pos-webhook.service.js';
import { AssistantService, type StoredMessage } from './assistant.service.js';
import { AssistantSettingsService, type AssistantConfig } from './assistant.settings.js';
import type { ProductCard } from './assistant.tools.js';

export const GRAPH_URL = 'https://graph.facebook.com';

export type Incoming = { id: string | null; from: string | null; name: string | null; type: string; text: string };

/** WhatsApp Business (Meta Cloud API) channel of the assistant, hosted with the shop. */
@Injectable()
export class WhatsAppService {
  private readonly logger = new Logger('WhatsApp');

  constructor(
    private readonly db: DbService,
    private readonly settings: AssistantSettingsService,
    private readonly assistant: AssistantService,
  ) {}

  isConfigured(c: AssistantConfig): boolean {
    return Boolean(c.wa_phone_number_id && c.wa_access_token && c.wa_app_secret);
  }

  /** Meta webhook verification handshake. */
  async verify(mode?: string, token?: string, challenge?: string): Promise<string | null> {
    const expected = (await this.settings.all()).wa_verify_token;
    return mode === 'subscribe' && expected && token && safeEqual(token, expected) ? String(challenge ?? '') : null;
  }

  /** X-Hub-Signature-256 check with the Meta app secret (required). */
  async validSignature(body: string, signature?: string): Promise<boolean> {
    const secret = (await this.settings.all()).wa_app_secret;
    if (!secret || !signature) return false;
    return safeEqual(`sha256=${await hmacHex(secret, body)}`, signature.trim());
  }

  parse(payload: any): { messages: Incoming[]; statuses: { id: string; status: string }[] } {
    const messages: Incoming[] = [];
    const statuses: { id: string; status: string }[] = [];
    for (const entry of payload?.entry ?? []) {
      for (const change of entry?.changes ?? []) {
        const value = change?.value ?? {};
        const names = new Map<string, string>((value.contacts ?? []).map((c: any) => [c?.wa_id ?? '', c?.profile?.name ?? null]));
        for (const m of value.messages ?? []) {
          const type = m?.type ?? 'text';
          const text =
            type === 'text'
              ? m?.text?.body
              : type === 'button'
                ? m?.button?.text
                : type === 'interactive'
                  ? (m?.interactive?.button_reply?.title ?? m?.interactive?.list_reply?.title)
                  : '';
          messages.push({ id: m?.id ?? null, from: m?.from ?? null, name: names.get(m?.from ?? '') ?? null, type, text: String(text ?? '').trim() });
        }
        for (const s of value.statuses ?? []) if (s?.id && s?.status) statuses.push({ id: s.id, status: s.status });
      }
    }
    return { messages, statuses };
  }

  /** One incoming WhatsApp message, end to end: stored once, answered, delivered. */
  async handleIncoming(incoming: Incoming, baseUrl: string): Promise<void> {
    if (!incoming.from || !incoming.id) return;
    if (await this.db.first('SELECT id FROM chat_messages WHERE external_id = ?', [incoming.id])) return;

    let conversation = await this.db.first<any>(
      `SELECT * FROM chat_conversations WHERE channel = 'whatsapp' AND contact_id = ? ORDER BY id DESC LIMIT 1`,
      [incoming.from],
    );
    if (!conversation) {
      conversation = await this.assistant.startConversation('whatsapp', {
        contact_id: incoming.from,
        contact_name: incoming.name,
        contact_phone: `+${incoming.from.replace(/^\+/, '')}`,
      });
    } else if (incoming.name && !conversation.contact_name) {
      await this.db.run('UPDATE chat_conversations SET contact_name = ? WHERE id = ?', [incoming.name, conversation.id]);
    }

    const config = await this.settings.all();
    await this.markRead(config, incoming.id);
    const text = incoming.text || `[Message non textuel reçu : ${incoming.type}]`;
    const reply = await this.assistant.reply(conversation, text, baseUrl, incoming.id);
    if (reply) await this.deliver(reply, incoming.from);
  }

  /** Sends a stored message to WhatsApp and records the result on it. */
  async deliver(message: StoredMessage, to: string): Promise<StoredMessage> {
    try {
      const id = await this.send(to, this.format(message.content, message.products));
      await this.assistant.setDelivery(message.id, id, 'sent', null);
      return { ...message, delivery_status: 'sent', error: null };
    } catch (err) {
      const error = String(err instanceof Error ? err.message : err).slice(0, 500);
      this.logger.warn(`WhatsApp send failed: ${error}`);
      await this.assistant.setDelivery(message.id, null, 'failed', error);
      return { ...message, delivery_status: 'failed', error };
    }
  }

  async send(to: string, text: string): Promise<string> {
    const c = await this.settings.all();
    if (!this.isConfigured(c)) throw new BadRequestException({ code: 'WHATSAPP_NOT_CONFIGURED', message: "WhatsApp n'est pas configuré." });
    const res = await fetch(this.endpoint(c, 'messages'), {
      method: 'POST',
      headers: { Authorization: `Bearer ${c.wa_access_token}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({
        messaging_product: 'whatsapp',
        recipient_type: 'individual',
        to: to.replace(/\D/g, ''),
        type: 'text',
        text: { preview_url: false, body: text.slice(0, 4000) },
      }),
      signal: AbortSignal.timeout(20_000),
    });
    const json: any = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(
        Number(json?.error?.code) === 131047
          ? "Plus de 24 h depuis le dernier message du client : WhatsApp n'autorise qu'un modèle de message approuvé."
          : `WhatsApp a refusé l'envoi : ${json?.error?.message ?? res.statusText}`,
      );
    }
    return String(json?.messages?.[0]?.id ?? '');
  }

  async markRead(c: AssistantConfig, messageId: string): Promise<void> {
    if (!this.isConfigured(c)) return;
    try {
      await fetch(this.endpoint(c, 'messages'), {
        method: 'POST',
        headers: { Authorization: `Bearer ${c.wa_access_token}`, 'Content-Type': 'application/json' },
        body: JSON.stringify({ messaging_product: 'whatsapp', status: 'read', message_id: messageId }),
        signal: AbortSignal.timeout(8000),
      });
    } catch {
      // Read receipts are best effort.
    }
  }

  async updateStatuses(statuses: { id: string; status: string }[]): Promise<void> {
    if (!statuses.length) return;
    await this.db.batch(statuses.map((s) => this.db.prepare('UPDATE chat_messages SET delivery_status = ? WHERE external_id = ?', [s.status, s.id])));
  }

  /** Phone number details: used by "Tester la connexion" in the POS. */
  async check(): Promise<Record<string, any>> {
    const c = await this.settings.all();
    if (!this.isConfigured(c)) {
      throw new BadRequestException({
        code: 'WHATSAPP_NOT_CONFIGURED',
        message: "Renseignez l'identifiant du numéro, le jeton d'accès et la clé secrète de l'application WhatsApp.",
      });
    }
    const res = await fetch(`${this.endpoint(c, '')}?fields=display_phone_number,verified_name,quality_rating`, {
      headers: { Authorization: `Bearer ${c.wa_access_token}` },
      signal: AbortSignal.timeout(15_000),
    });
    const json: any = await res.json().catch(() => ({}));
    if (!res.ok) throw new BadRequestException({ code: 'WHATSAPP_ERROR', message: `WhatsApp : ${json?.error?.message ?? res.statusText}` });
    return json;
  }

  /** Assistant Markdown → WhatsApp formatting, plus product links. */
  format(text: string, products: ProductCard[] = []): string {
    let out = text
      .replace(/\*\*(.+?)\*\*/gs, '*$1*')
      .replace(/^#+\s*/gm, '')
      .replace(/\[(.+?)\]\((.+?)\)/g, '$1 ($2)');
    const links = products
      .filter((p) => p.url && !out.includes(p.url))
      .slice(0, 3)
      .map((p) => `🔗 ${p.name} : ${p.url}`);
    if (links.length) out = `${out.trim()}\n\n${links.join('\n')}`;
    return out.trim();
  }

  private endpoint(c: AssistantConfig, path: string): string {
    // WHATSAPP_GRAPH_URL only exists for the local end-to-end tests (fake Meta API).
    const base = (env.WHATSAPP_GRAPH_URL || GRAPH_URL).replace(/\/+$/, '');
    return `${base}/${c.wa_graph_version || 'v21.0'}/${c.wa_phone_number_id}/${path}`.replace(/\/+$/, '');
  }
}
