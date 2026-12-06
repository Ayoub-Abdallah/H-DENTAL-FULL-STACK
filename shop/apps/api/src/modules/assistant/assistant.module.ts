import { Module } from '@nestjs/common';
import { OrdersModule } from '../orders/orders.module.js';
import { PosKeyGuard } from '../integration/pos-key.guard.js';
import { AssistantIntegrationController } from './assistant-integration.controller.js';
import { AssistantService } from './assistant.service.js';
import { AssistantSettingsService } from './assistant.settings.js';
import { AssistantToolsService } from './assistant.tools.js';
import { ChatController, WhatsAppController } from './chat.controller.js';
import { WhatsAppService } from './whatsapp.service.js';

/** AI assistant hosted with the shop: site chat, WhatsApp, and its management API for the POS. */
@Module({
  imports: [OrdersModule],
  controllers: [ChatController, WhatsAppController, AssistantIntegrationController],
  providers: [AssistantSettingsService, AssistantToolsService, AssistantService, WhatsAppService, PosKeyGuard],
})
export class AssistantModule {}
