import { BadRequestException, Body, Controller, Delete, Get, HttpCode, Param, Post, Query, Req, UseGuards } from '@nestjs/common';
import type { Request } from 'express';
import { z } from 'zod';
import { DbService } from '../../common/db.service.js';
import { siteUrl } from '../../common/request.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { PosKeyGuard } from '../integration/pos-key.guard.js';
import { AssistantService } from './assistant.service.js';
import { ASSISTANT_DEFAULTS, ASSISTANT_SECRETS, AssistantSettingsService } from './assistant.settings.js';
import { WhatsAppService } from './whatsapp.service.js';

const settingsSchema = z.object({
  settings: z.record(z.string().regex(/^[a-z_]{2,40}$/), z.union([z.string().max(20_000), z.number(), z.boolean(), z.null()])),
  clear: z.array(z.enum(ASSISTANT_SECRETS)).max(3).default([]),
});

const knowledgeSchema = z.object({
  articles: z
    .array(
      z.object({
        pos_id: z.number().int().positive(),
        title: z.string().trim().min(1).max(300),
        content: z.string().trim().min(1).max(20_000),
        category: z.string().trim().max(100).nullable().optional(),
        tags: z.string().trim().max(500).nullable().optional(),
        is_active: z.boolean().default(true),
      }),
    )
    .max(2000),
});

/** Tools called by the model for an answer (names and arguments), for the POS inbox. */
function toolCalls(parts: string | null): { name: string; args: unknown }[] {
  try {
    const turns = JSON.parse(parts || '[]') as { role: string; parts: Record<string, any>[] }[];
    return turns
      .filter((t) => t.role === 'model')
      .flatMap((t) => t.parts ?? [])
      .filter((p) => p.functionCall)
      .map((p) => ({ name: String(p.functionCall.name), args: p.functionCall.args ?? {} }));
  } catch {
    return [];
  }
}

const replySchema = z.object({ message: z.string().trim().min(1).max(4000), author: z.string().trim().max(120).nullable().optional() });
const statusSchema = z.object({ status: z.enum(['bot', 'human', 'closed']).optional(), needs_attention: z.boolean().optional() });
const playgroundSchema = z.object({ message: z.string().trim().min(1).max(2000), token: z.string().trim().max(64).nullable().optional() });

/**
 * Management of the hosted assistant by the H Dental POS: settings and knowledge base are pushed,
 * conversations / messages / demands are pulled into the POS inbox, the team replies from there.
 */
@Controller('integration/assistant')
@UseGuards(PosKeyGuard)
export class AssistantIntegrationController {
  constructor(
    private readonly db: DbService,
    private readonly settings: AssistantSettingsService,
    private readonly assistant: AssistantService,
    private readonly whatsApp: WhatsAppService,
  ) {}

  @Get('settings')
  async getSettings(@Req() req: Request) {
    const counts = await this.db.first<{ articles: number; conversations: number }>(
      `SELECT (SELECT COUNT(*) FROM kb_articles WHERE is_active = 1) AS articles, (SELECT COUNT(*) FROM chat_conversations WHERE channel != 'test') AS conversations`,
    );
    return {
      settings: await this.settings.forPos(),
      articles: counts?.articles ?? 0,
      conversations: counts?.conversations ?? 0,
      whatsapp_webhook_url: `${siteUrl(req)}/api/whatsapp/webhook`,
      site_url: siteUrl(req),
    };
  }

  @Post('settings')
  @HttpCode(200)
  async saveSettings(@Body(new ZodPipe(settingsSchema)) dto: z.infer<typeof settingsSchema>) {
    const known = Object.fromEntries(Object.entries(dto.settings).filter(([k]) => k in ASSISTANT_DEFAULTS));
    await this.settings.save(known, dto.clear);
    return { saved: Object.keys(known).length };
  }

  /** Replaces the knowledge base with the POS articles (matched by POS id). */
  @Post('knowledge')
  @HttpCode(200)
  async knowledge(@Body(new ZodPipe(knowledgeSchema)) dto: z.infer<typeof knowledgeSchema>) {
    const ids = dto.articles.map((a) => a.pos_id);
    const statements = [
      ids.length
        ? this.db.prepare(`DELETE FROM kb_articles WHERE pos_id IS NULL OR pos_id NOT IN (${ids.map(() => '?').join(',')})`, ids)
        : this.db.prepare(`DELETE FROM kb_articles`),
      ...dto.articles.map((a) =>
        this.db.prepare(
          `INSERT INTO kb_articles (pos_id, title, content, category, tags, is_active) VALUES (?, ?, ?, ?, ?, ?)
           ON CONFLICT(pos_id) DO UPDATE SET title = excluded.title, content = excluded.content, category = excluded.category,
             tags = excluded.tags, is_active = excluded.is_active, updated_at = datetime('now')`,
          [a.pos_id, a.title, a.content, a.category ?? null, a.tags ?? null, a.is_active ? 1 : 0],
        ),
      ),
    ];
    for (let i = 0; i < statements.length; i += 90) await this.db.batch(statements.slice(i, i + 90));
    return { articles: dto.articles.length };
  }

  /**
   * Changes since the POS cursors: conversations updated since `since`, messages and demands after the given ids.
   * Test conversations (POS playground) stay out of the inbox.
   */
  @Get('feed')
  async feed(@Query('since') since?: string, @Query('after_message') afterMessage?: string, @Query('after_demand') afterDemand?: string) {
    const cursor = since && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(since) ? since : '1970-01-01 00:00:00';
    const [conversations, messages, demands] = await Promise.all([
      this.db.all<Record<string, any>>(
        `SELECT * FROM chat_conversations WHERE channel != 'test' AND updated_at >= ? ORDER BY updated_at, id LIMIT 300`,
        [cursor],
      ),
      this.db.all<Record<string, any>>(
        `SELECT m.id, c.token, m.role, m.content, m.products, m.parts, m.tokens_in, m.tokens_out, m.latency_ms, m.external_id, m.delivery_status,
                m.error, m.author, m.created_at
           FROM chat_messages m JOIN chat_conversations c ON c.id = m.conversation_id
          WHERE m.id > ? AND c.channel != 'test' ORDER BY m.id LIMIT 500`,
        [Number(afterMessage) || 0],
      ),
      this.db.all<Record<string, any>>(
        `SELECT d.id, c.token, d.channel, d.type, d.query, d.product_sku, d.results_count, d.created_at
           FROM chat_demands d JOIN chat_conversations c ON c.id = d.conversation_id
          WHERE d.id > ? AND c.channel != 'test' ORDER BY d.id LIMIT 500`,
        [Number(afterDemand) || 0],
      ),
    ]);
    // Delivery updates (WhatsApp statuses) touch older messages: send the recent ones of updated conversations again.
    const updatedTokens = conversations.map((c) => c.token);
    const refreshed = updatedTokens.length
      ? await this.db.all<Record<string, any>>(
          `SELECT m.id, c.token, m.delivery_status, m.error, m.external_id FROM chat_messages m JOIN chat_conversations c ON c.id = m.conversation_id
            WHERE c.token IN (${updatedTokens.map(() => '?').join(',')}) AND m.delivery_status IS NOT NULL AND m.id <= ?
            ORDER BY m.id DESC LIMIT 200`,
          [...updatedTokens, Number(afterMessage) || 0],
        )
      : [];
    return {
      conversations: conversations.map((c) => ({ ...c, needs_attention: !!c.needs_attention, meta: JSON.parse(c.meta || '{}') })),
      messages: messages.map(({ parts, ...m }) => ({ ...m, products: JSON.parse(m.products || '[]'), tools: toolCalls(parts) })),
      deliveries: refreshed,
      demands,
      cursor: {
        since: conversations.length ? conversations[conversations.length - 1].updated_at : cursor,
        after_message: messages.length ? messages[messages.length - 1].id : Number(afterMessage) || 0,
        after_demand: demands.length ? demands[demands.length - 1].id : Number(afterDemand) || 0,
      },
      more: conversations.length === 300 || messages.length === 500 || demands.length === 500,
    };
  }

  /** Reply written by a team member in the POS; sent on WhatsApp when the conversation comes from there. */
  @Post('conversations/:token/reply')
  @HttpCode(200)
  async reply(@Param('token') token: string, @Body(new ZodPipe(replySchema)) dto: z.infer<typeof replySchema>) {
    const conversation = await this.assistant.conversationOrFail(token);
    if (conversation.channel === 'whatsapp') {
      const last = (conversation as any).last_customer_message_at as string | null;
      if (!last || Date.now() - Date.parse(`${last.replace(' ', 'T')}Z`) > 24 * 3600 * 1000) {
        throw new BadRequestException({
          code: 'WHATSAPP_WINDOW_CLOSED',
          message: "Plus de 24 h depuis le dernier message du client : WhatsApp n'autorise plus de réponse libre.",
        });
      }
    }
    let message = await this.assistant.agentReply(conversation, dto.message, dto.author ?? null);
    if (conversation.channel === 'whatsapp' && conversation.contact_id) message = await this.whatsApp.deliver(message, conversation.contact_id);
    return { message, status: 'human' };
  }

  @Post('conversations/:token/status')
  @HttpCode(200)
  async status(@Param('token') token: string, @Body(new ZodPipe(statusSchema)) dto: z.infer<typeof statusSchema>) {
    const conversation = await this.assistant.conversationOrFail(token);
    const needs = dto.needs_attention !== undefined ? (dto.needs_attention ? 1 : 0) : dto.status && dto.status !== 'human' ? 0 : null;
    await this.db.run(
      `UPDATE chat_conversations SET status = COALESCE(?, status), needs_attention = COALESCE(?, needs_attention), updated_at = datetime('now') WHERE id = ?`,
      [dto.status ?? null, needs, conversation.id],
    );
    return this.assistant.conversation(token);
  }

  /** Deletes a conversation with its messages and demands (orders it produced stay, unlinked). */
  @Delete('conversations/:token')
  async deleteConversation(@Param('token') token: string) {
    const conversation = await this.assistant.conversationOrFail(token);
    await this.db.batch([
      this.db.prepare('UPDATE orders SET conversation_id = NULL WHERE conversation_id = ?', [conversation.id]),
      this.db.prepare('DELETE FROM chat_demands WHERE conversation_id = ?', [conversation.id]),
      this.db.prepare('DELETE FROM chat_messages WHERE conversation_id = ?', [conversation.id]),
      this.db.prepare('DELETE FROM chat_conversations WHERE id = ?', [conversation.id]),
    ]);
    return { deleted: true };
  }

  /** Test conversation from the POS settings page, answered by the real hosted assistant. */
  @Post('playground')
  @HttpCode(200)
  async playground(@Req() req: Request, @Body(new ZodPipe(playgroundSchema)) dto: z.infer<typeof playgroundSchema>) {
    let conversation = dto.token ? await this.assistant.conversation(dto.token) : null;
    if (!conversation || conversation.channel !== 'test') conversation = await this.assistant.startConversation('test', { contact_name: 'Test POS' });
    const reply = await this.assistant.reply(conversation, dto.message, siteUrl(req));
    const config = await this.settings.all();
    return { token: conversation.token, reply, mode: config.api_key ? 'ai' : 'offline', model: config.model };
  }

  @Post('whatsapp/check')
  @HttpCode(200)
  whatsappCheck() {
    return this.whatsApp.check();
  }
}
