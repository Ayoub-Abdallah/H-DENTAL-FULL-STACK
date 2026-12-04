import { z } from 'zod';

const phone = z.string().trim().min(9, 'Invalid phone').max(20).regex(/^[+0-9 ()-]+$/, 'Invalid phone');

export const registerSchema = z.object({
  fullName: z.string().trim().min(2).max(120),
  email: z.email().trim().toLowerCase(),
  password: z.string().min(8, 'Password must be at least 8 characters').max(128),
  phone: phone.optional().or(z.literal('')),
  company: z.string().trim().max(160).optional(),
});
export type RegisterDto = z.infer<typeof registerSchema>;

export const loginSchema = z.object({
  email: z.email().trim().toLowerCase(),
  password: z.string().min(1).max(128),
});
export type LoginDto = z.infer<typeof loginSchema>;

export const profileSchema = z.object({
  fullName: z.string().trim().min(2).max(120).optional(),
  phone: phone.optional().or(z.literal('')),
  company: z.string().trim().max(160).optional(),
  wilaya: z.string().trim().max(80).optional(),
  commune: z.string().trim().max(80).optional(),
  address: z.string().trim().max(300).optional(),
});
export type ProfileDto = z.infer<typeof profileSchema>;

export const passwordSchema = z.object({
  currentPassword: z.string().min(1),
  newPassword: z.string().min(8, 'Password must be at least 8 characters').max(128),
  locale: z.enum(['fr', 'ar', 'en']).default('fr'),
});
export type PasswordDto = z.infer<typeof passwordSchema>;

const locale = z.enum(['fr', 'ar', 'en']).default('fr');
const code = z.string().trim().regex(/^\d{6}$/, 'The code has 6 digits');

export const forgotSchema = z.object({ email: z.email().trim().toLowerCase(), locale });
export type ForgotDto = z.infer<typeof forgotSchema>;

export const verifyCodeSchema = z.object({ email: z.email().trim().toLowerCase(), code });
export type VerifyCodeDto = z.infer<typeof verifyCodeSchema>;

export const resetSchema = z.object({
  email: z.email().trim().toLowerCase(),
  code,
  password: z.string().min(8, 'Password must be at least 8 characters').max(128),
  locale,
});
export type ResetDto = z.infer<typeof resetSchema>;
