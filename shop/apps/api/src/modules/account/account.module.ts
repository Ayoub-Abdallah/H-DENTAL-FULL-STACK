import { Module } from '@nestjs/common';
import { OrdersModule } from '../orders/orders.module.js';
import { AccountController } from './account.controller.js';

@Module({ imports: [OrdersModule], controllers: [AccountController] })
export class AccountModule {}
