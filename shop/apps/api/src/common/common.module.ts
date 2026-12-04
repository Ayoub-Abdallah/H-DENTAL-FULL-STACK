import { Global, Module } from '@nestjs/common';
import { DbService } from './db.service.js';
import { SettingsService } from './settings.service.js';
import { JwtService } from './auth/jwt.service.js';
import { AuthGuard, OptionalAuthGuard, AdminGuard } from './auth/guards.js';
import { MailService } from './mail/mail.service.js';
import { NotifierService } from './mail/notifier.service.js';
import { RateLimitService } from './rate-limit.service.js';
import { PosWebhookService } from './pos-webhook.service.js';

@Global()
@Module({
  providers: [DbService, SettingsService, JwtService, AuthGuard, OptionalAuthGuard, AdminGuard, MailService, NotifierService, RateLimitService, PosWebhookService],
  exports: [DbService, SettingsService, JwtService, AuthGuard, OptionalAuthGuard, AdminGuard, MailService, NotifierService, RateLimitService, PosWebhookService],
})
export class CommonModule {}
