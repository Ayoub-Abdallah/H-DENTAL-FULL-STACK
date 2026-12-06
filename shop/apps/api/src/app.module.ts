import { Module } from '@nestjs/common';
import { CommonModule } from './common/common.module.js';
import { AuthModule } from './modules/auth/auth.module.js';
import { CatalogModule } from './modules/catalog/catalog.module.js';
import { OrdersModule } from './modules/orders/orders.module.js';
import { AccountModule } from './modules/account/account.module.js';
import { MediaModule } from './modules/media/media.module.js';
import { ContentModule } from './modules/content/content.module.js';
import { AdminModule } from './modules/admin/admin.module.js';
import { IntegrationModule } from './modules/integration/integration.module.js';
import { AssistantModule } from './modules/assistant/assistant.module.js';

@Module({
  imports: [
    CommonModule,
    AuthModule,
    CatalogModule,
    OrdersModule,
    AccountModule,
    MediaModule,
    ContentModule,
    AdminModule,
    IntegrationModule,
    AssistantModule,
  ],
})
export class AppModule {}
