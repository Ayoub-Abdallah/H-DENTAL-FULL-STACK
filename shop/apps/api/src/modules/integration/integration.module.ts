import { Module } from '@nestjs/common';
import { MediaModule } from '../media/media.module.js';
import { OrdersModule } from '../orders/orders.module.js';
import { IntegrationController } from './integration.controller.js';
import { IntegrationService } from './integration.service.js';
import { PosKeyGuard } from './pos-key.guard.js';

@Module({
  imports: [OrdersModule, MediaModule],
  controllers: [IntegrationController],
  providers: [IntegrationService, PosKeyGuard],
  exports: [IntegrationService],
})
export class IntegrationModule {}
