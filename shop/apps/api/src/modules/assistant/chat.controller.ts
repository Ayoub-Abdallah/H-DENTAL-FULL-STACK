import { Body, Controller, ForbiddenException, Get, HttpCode, HttpException, HttpStatus, NotFoundException, Post, Query, Req, Res, UnprocessableEntityException } from '@nestjs/common';
import type { Request, Response } from 'express';
import { env, waitUntil } from 'cloudflare:workers';
import { z } from 'zod';
import { RateLimitService } from '../../common/rate-limit.service.js';
import { clientIp, siteUrl } from '../../common/request.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { AssistantService, type StoredMessage } from './assistant.service.js';
import { AssistantSettingsService } from './assistant.settings.js';
import { WhatsAppService } from './whatsapp.service.js';

const sessionSchema = z.object({
  page_url: z.string().trim().max(500).optional().nullable(),
  language: z.string().trim().max(8).optional().nullable(),
});
const messageSchema = z.object({
  token: z.string().trim().min(32).max(64),
  message: z.string().trim().min(1).max(1000),
  language: z.string().trim().max(8).optional().nullable(),
});

function present(m: StoredMessage) {
  return {
    id: m.id,
    role: m.role,
    content: m.content,
    products: (m.products ?? []).map((p) => ({
      name: p.name,
      reference: p.reference,
      brand: p.brand,
      price: p.price,
      unit: p.unit,
      availability: p.availability,
      status: p.status,
      image: p.image,
      url: p.url,
    })),
    created_at: m.created_at,
  };
}

/**
 * Public API of the chat widget shown on the shop (same origin). Answers come from the assistant
 * configured in the POS; abuse is limited per IP and per conversation.
 */
@Controller('chat')
export class ChatController {
  constructor(
    private readonly assistant: AssistantService,
    private readonly settings: AssistantSettingsService,
    private readonly limits: RateLimitService,
  ) {}

  private async guard(req: Request) {
    const config = await this.settings.all();
    if (!config.widget_enabled) throw new ForbiddenException({ code: 'CHAT_DISABLED', message: 'Le chat est désactivé.' });
    // The widget only runs on this site: another site cannot spend the assistant's quota.
    const origin = String(req.headers.origin ?? '');
    if (origin) {
      const host = origin.replace(/^https?:\/\//, '');
      const allowed = [String(req.headers.host ?? ''), (env.APP_URL ?? '').trim().replace(/^https?:\/\//, '').replace(/\/+$/, '')].filter(Boolean);
      if (!allowed.includes(host)) throw new ForbiddenException({ code: 'ORIGIN_NOT_ALLOWED', message: 'Origine non autorisée.' });
    }
    return config;
  }

  private async limit(key: string, max: number, windowSeconds: number) {
    // Local end-to-end tests send many messages from one address in a few seconds.
    const allowed = max * Math.max(1, Number(env.CHAT_RATE_MULTIPLIER) || 1);
    if ((await this.limits.count(key, windowSeconds)) >= allowed) {
      throw new HttpException({ code: 'TOO_MANY_MESSAGES', message: 'Trop de messages, patientez quelques secondes.' }, HttpStatus.TOO_MANY_REQUESTS);
    }
    await this.limits.hit(key);
  }

  @Get('config')
  async config(@Req() req: Request) {
    const c = await this.guard(req);
    return {
      name: c.name,
      title: c.widget_title,
      subtitle: c.widget_subtitle,
      // Shop theme: navy → cyan. The former default blue of the POS settings is replaced by the theme.
      color: c.widget_color && c.widget_color.toLowerCase() !== '#0f5ffd' ? c.widget_color : '#1b266e',
      accent: '#0f96c7',
      position: c.widget_position,
      greeting: c.greeting,
      logo: '/images/h-dental-logo.png',
      whatsapp: c.wa_enabled && c.wa_display_phone ? c.wa_display_phone.replace(/\D/g, '') : null,
    };
  }

  @Post('session')
  @HttpCode(200)
  async session(@Req() req: Request, @Body(new ZodPipe(sessionSchema)) dto: z.infer<typeof sessionSchema>) {
    const c = await this.guard(req);
    await this.limit(`chat-session:${clientIp(req)}`, 10, 600);
    const conversation = await this.assistant.startConversation('web', {
      page_url: dto.page_url ? dto.page_url.slice(0, 250) : null,
      language: dto.language ? dto.language.slice(0, 2).toLowerCase() : null,
      ip_address: clientIp(req),
    });
    return { token: conversation.token, greeting: c.greeting };
  }

  @Post('message')
  @HttpCode(200)
  async message(@Req() req: Request, @Body(new ZodPipe(messageSchema)) dto: z.infer<typeof messageSchema>) {
    await this.guard(req);
    const conversation = await this.assistant.conversation(dto.token);
    if (!conversation || conversation.channel !== 'web') throw new NotFoundException({ code: 'CONVERSATION_EXPIRED', message: 'Conversation expirée, rechargez la page.' });
    await this.limit(`chat-ip:${clientIp(req)}`, 20, 60);
    await this.limit(`chat-conv:${conversation.id}`, 8, 60);
    if ((conversation as any).messages_count >= 300) {
      throw new UnprocessableEntityException({ code: 'CONVERSATION_TOO_LONG', message: 'Cette conversation est trop longue : ouvrez-en une nouvelle.' });
    }
    const language = dto.language ? dto.language.slice(0, 2).toLowerCase() : null;
    if (language && language !== conversation.language) {
      await this.assistant.setLanguage(conversation, language);
    }
    const reply = await this.assistant.reply(conversation, dto.message.replace(/<[^>]*>/g, ''), siteUrl(req));
    return { reply: reply ? present(reply) : null, status: conversation.status, last_id: await this.assistant.lastMessageId(conversation.id) };
  }

  /** Messages after a given id: lets the widget show the replies of a team member who took over. */
  @Get('messages')
  async messages(@Req() req: Request, @Query('token') token = '', @Query('after') after = '0') {
    await this.guard(req);
    const conversation = token.length >= 32 ? await this.assistant.conversation(token) : null;
    if (!conversation || conversation.channel !== 'web') throw new NotFoundException({ code: 'CONVERSATION_NOT_FOUND', message: 'Conversation introuvable.' });
    await this.limit(`chat-poll:${clientIp(req)}`, 40, 60);
    const messages = await this.assistant.messagesAfter(conversation.id, Number(after) || 0);
    return { data: messages.map(present), status: conversation.status };
  }
}

/** WhatsApp Business webhook (Meta): verification handshake and incoming messages. */
@Controller('whatsapp')
export class WhatsAppController {
  constructor(private readonly whatsApp: WhatsAppService) {}

  @Get('webhook')
  async verify(@Query('hub.mode') mode: string, @Query('hub.verify_token') token: string, @Query('hub.challenge') challenge: string, @Res() res: Response) {
    const answer = await this.whatsApp.verify(mode, token, challenge);
    if (answer === null) return res.status(403).type('text/plain').send('Forbidden');
    return res.status(200).type('text/plain').send(answer);
  }

  @Post('webhook')
  @HttpCode(200)
  async receive(@Req() req: Request & { rawBody?: Buffer }) {
    const raw = req.rawBody ? req.rawBody.toString('utf8') : JSON.stringify(req.body ?? {});
    if (!(await this.whatsApp.validSignature(raw, String(req.headers['x-hub-signature-256'] ?? '')))) {
      throw new ForbiddenException({ code: 'INVALID_SIGNATURE', message: 'Invalid signature' });
    }
    const { messages, statuses } = this.whatsApp.parse(req.body);
    const base = siteUrl(req);
    // Meta gets its 200 right away; the answers are written and sent in the background.
    waitUntil(
      (async () => {
        await this.whatsApp.updateStatuses(statuses);
        for (const m of messages) await this.whatsApp.handleIncoming(m, base);
      })().catch((err) => console.error('WhatsApp processing failed', err)),
    );
    return { ok: true, received: messages.length };
  }
}
