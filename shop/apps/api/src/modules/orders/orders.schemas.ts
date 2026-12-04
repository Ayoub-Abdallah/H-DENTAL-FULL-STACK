import { z } from 'zod';

export const cartItemsSchema = z
  .array(z.object({ productId: z.coerce.number().int().positive(), quantity: z.coerce.number().int().min(1).max(999) }))
  .min(1)
  .max(100);

export const quoteSchema = z.object({
  items: cartItemsSchema,
  country: z.string().trim().length(2).toUpperCase().default('DZ'),
});
export type QuoteDto = z.infer<typeof quoteSchema>;

export const checkoutSchema = z.object({
  items: cartItemsSchema,
  customer: z.object({
    fullName: z.string().trim().min(2).max(120),
    phone: z.string().trim().min(9).max(20).regex(/^[+0-9 ()-]+$/, 'Invalid phone'),
    email: z.email().trim().toLowerCase().optional().or(z.literal('')),
    company: z.string().trim().max(160).optional(),
  }),
  shipping: z.object({
    country: z.string().trim().length(2).toUpperCase().default('DZ'),
    wilaya: z.string().trim().min(2).max(80),
    commune: z.string().trim().max(80).optional(),
    address: z.string().trim().min(4).max(300),
  }),
  paymentMethod: z.enum(['cod', 'bank_transfer']),
  notes: z.string().trim().max(1000).optional(),
  locale: z.enum(['fr', 'ar', 'en']).default('fr'),
  saveAddress: z.boolean().optional(),
});
export type CheckoutDto = z.infer<typeof checkoutSchema>;
