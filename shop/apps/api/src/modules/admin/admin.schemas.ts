import { z } from 'zod';

const text = (max: number) => z.string().trim().max(max);
const optText = (max: number) => z.string().trim().max(max).optional().nullable();
const slug = z.string().trim().toLowerCase().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, 'Invalid slug').max(80);

export const productSchema = z.object({
  slug: slug.optional().or(z.literal('')),
  sku: text(60).min(1),
  categoryId: z.coerce.number().int().positive().nullable().optional(),
  brandId: z.coerce.number().int().positive().nullable().optional(),
  name: z.object({ fr: text(200).min(1), ar: text(200).min(1), en: text(200).min(1) }),
  short: z.object({ fr: optText(400), ar: optText(400), en: optText(400) }).partial().optional(),
  description: z.object({ fr: optText(10000), ar: optText(10000), en: optText(10000) }).partial().optional(),
  specs: z
    .array(z.object({ label: z.object({ fr: text(80), ar: text(80), en: text(80) }), value: text(200) }))
    .max(40)
    .default([]),
  price: z.coerce.number().int().min(0),
  compareAtPrice: z.coerce.number().int().min(0).nullable().optional(),
  stock: z.coerce.number().int().min(0),
  unit: optText(80),
  imageKey: optText(300),
  gallery: z.array(text(300)).max(12).default([]),
  badge: z.enum(['top', 'new', 'promo']).nullable().optional(),
  isFeatured: z.boolean().default(false),
  isActive: z.boolean().default(true),
});
export type ProductInput = z.infer<typeof productSchema>;

export const categorySchema = z.object({
  slug: slug.optional().or(z.literal('')),
  name: z.object({ fr: text(120).min(1), ar: text(120).min(1), en: text(120).min(1) }),
  description: z.object({ fr: optText(1000), ar: optText(1000), en: optText(1000) }).partial().optional(),
  imageKey: optText(300),
  sortOrder: z.coerce.number().int().default(0),
  isActive: z.boolean().default(true),
});
export type CategoryInput = z.infer<typeof categorySchema>;

export const brandSchema = z.object({
  slug: slug.optional().or(z.literal('')),
  name: text(120).min(1),
  logoKey: optText(300),
  country: optText(80),
  website: optText(300),
  sortOrder: z.coerce.number().int().default(0),
  isActive: z.boolean().default(true),
});
export type BrandInput = z.infer<typeof brandSchema>;

export const statusSchema = z.object({
  status: z.enum(['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled']),
  note: z.string().trim().max(500).optional(),
  notify: z.boolean().optional(),
});

export const customerPatchSchema = z.object({
  role: z.enum(['customer', 'admin']).optional(),
  isActive: z.boolean().optional(),
});

export const settingsSchema = z.record(z.string().regex(/^[a-z_]{2,40}$/), z.string().max(2000));
