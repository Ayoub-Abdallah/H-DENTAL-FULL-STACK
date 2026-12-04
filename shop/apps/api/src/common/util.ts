export function slugify(input: string): string {
  return input
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[™®©]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 80);
}

export function orderNumber(): string {
  const d = new Date();
  const ymd = `${String(d.getUTCFullYear()).slice(2)}${String(d.getUTCMonth() + 1).padStart(2, '0')}${String(
    d.getUTCDate(),
  ).padStart(2, '0')}`;
  const rand = crypto.getRandomValues(new Uint32Array(1))[0] % 100000;
  return `HD-${ymd}-${String(rand).padStart(5, '0')}`;
}

export type Locale = 'fr' | 'ar' | 'en';
export const LOCALES: Locale[] = ['fr', 'ar', 'en'];

export function pickLocale(value: unknown): Locale {
  return LOCALES.includes(value as Locale) ? (value as Locale) : 'fr';
}

export function toInt(value: unknown, fallback: number): number {
  const n = Number.parseInt(String(value ?? ''), 10);
  return Number.isFinite(n) ? n : fallback;
}

export function likeEscape(q: string): string {
  return q.replace(/[\\%_]/g, (c) => `\\${c}`);
}
