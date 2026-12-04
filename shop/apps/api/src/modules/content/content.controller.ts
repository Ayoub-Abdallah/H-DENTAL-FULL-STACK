import { Body, Controller, Get, Post, Req } from '@nestjs/common';
import type { Request } from 'express';
import { MailService } from '../../common/mail/mail.service.js';
import { NotifierService } from '../../common/mail/notifier.service.js';
import { siteUrl } from '../../common/request.js';
import { z } from 'zod';
import { DbService } from '../../common/db.service.js';
import { PUBLIC_SETTINGS, SettingsService } from '../../common/settings.service.js';
import { ZodPipe } from '../../common/zod.pipe.js';

const contactSchema = z.object({
  name: z.string().trim().min(2).max(120),
  email: z.email().trim(),
  phone: z.string().trim().max(20).optional(),
  subject: z.string().trim().max(160).optional(),
  message: z.string().trim().min(10).max(5000),
});

@Controller()
export class ContentController {
  constructor(
    private readonly db: DbService,
    private readonly settings: SettingsService,
    private readonly notifier: NotifierService,
    private readonly mail: MailService,
  ) {}

  @Get('settings')
  async publicSettings() {
    const all = await this.settings.all();
    // password_reset tells the login page whether "Forgot password?" can e-mail a code.
    return { ...Object.fromEntries(PUBLIC_SETTINGS.map((k) => [k, all[k] ?? ''])), password_reset: this.mail.available ? '1' : '0' };
  }

  @Post('contact')
  async contact(@Body(new ZodPipe(contactSchema)) dto: z.infer<typeof contactSchema>, @Req() req: Request) {
    await this.db.run('INSERT INTO messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)', [
      dto.name,
      dto.email,
      dto.phone || null,
      dto.subject || null,
      dto.message,
    ]);
    await this.notifier.contactMessage(dto, siteUrl(req)).catch((err) => console.error('Contact alert failed', err));
    return { ok: true };
  }

  @Get('health')
  health() {
    return { ok: true, time: new Date().toISOString() };
  }
}
