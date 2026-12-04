import { z } from 'zod';
import { ORDER_STATUSES } from '../orders/orders.service.js';

export const statusSchema = z.object({
  status: z.enum(ORDER_STATUSES),
  note: z.string().trim().max(500).optional(),
  notify: z.boolean().optional().default(true),
});
export type StatusDto = z.infer<typeof statusSchema>;

export const stockSchema = z.object({
  items: z
    .array(
      z.object({
        sku: z.string().trim().min(1).max(80),
        stock: z.number().int().min(0).max(10_000_000),
        price: z.number().int().min(0).max(1_000_000_000).optional(),
        active: z.boolean().optional(),
      }),
    )
    .min(1)
    .max(1000),
});
export type StockDto = z.infer<typeof stockSchema>;
