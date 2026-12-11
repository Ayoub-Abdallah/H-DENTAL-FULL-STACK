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

const text = (max: number) => z.string().trim().max(max);
const optText = (max: number) => z.string().trim().max(max).optional().nullable();
const translated = (max: number) => z.object({ fr: text(max).min(1), ar: optText(max), en: optText(max) });
const optTranslated = (max: number) => z.object({ fr: optText(max), ar: optText(max), en: optText(max) }).partial().optional().nullable();
const ref = z.string().trim().min(1).max(60);

/**
 * Catalogue published by the POS. Categories and brands are matched by their POS reference,
 * products by SKU. Missing Arabic / English texts fall back to French.
 * `images` holds R2 keys returned by /integration/uploads (first = main image);
 * leave it out to keep the images already online.
 */
export const catalogSchema = z.object({
  categories: z
    .array(
      z.object({
        ref,
        name: translated(120),
        description: optTranslated(1000),
        sortOrder: z.number().int().min(-100000).max(100000).default(0),
        active: z.boolean().default(true),
      }),
    )
    .max(200)
    .default([]),
  brands: z
    .array(z.object({ ref, name: text(120).min(1), country: optText(80), active: z.boolean().default(true) }))
    .max(200)
    .default([]),
  products: z
    .array(
      z.object({
        sku: text(80).min(1),
        name: translated(200),
        short: optTranslated(400),
        description: optTranslated(10000),
        categoryRef: ref.nullable().optional(),
        brandRef: ref.nullable().optional(),
        price: z.number().int().min(0).max(1_000_000_000),
        compareAtPrice: z.number().int().min(0).max(1_000_000_000).nullable().optional(),
        stock: z.number().int().min(0).max(10_000_000),
        unit: optText(80),
        badge: z.enum(['top', 'new', 'promo']).nullable().optional(),
        featured: z.boolean().default(false),
        active: z.boolean().default(true),
        images: z.array(text(300).min(1)).max(12).optional(),
      }),
    )
    .max(100)
    .default([]),
});
export type CatalogDto = z.infer<typeof catalogSchema>;

export const hideOthersSchema = z.object({
  keepSkus: z.array(text(80).min(1)).max(5000),
  hideEmptyCategories: z.boolean().default(true),
});
export type HideOthersDto = z.infer<typeof hideOthersSchema>;

/** Products the POS keeps: everything else that the POS does not manage is deleted for good. */
export const purgeOthersSchema = z.object({
  keepSkus: z.array(text(80).min(1)).max(5000),
});
export type PurgeOthersDto = z.infer<typeof purgeOthersSchema>;

const optionalText = (max: number) => z.string().trim().max(max).optional();
const optionalUrl = z
  .string()
  .trim()
  .max(300)
  .refine((v) => v === '' || /^https:\/\//.test(v), 'https:// link expected')
  .optional();

/** Shop settings managed from the POS: prices shown or not, contact details, social links. */
export const shopSettingsSchema = z.object({
  show_prices: z.boolean().optional(),
  contact_phone: optionalText(60),
  contact_email: optionalText(120),
  contact_address: optionalText(300),
  facebook_url: optionalUrl,
  instagram_url: optionalUrl,
  youtube_url: optionalUrl,
});
export type ShopSettingsDto = z.infer<typeof shopSettingsSchema>;
