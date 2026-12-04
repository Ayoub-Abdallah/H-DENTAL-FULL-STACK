import type { Lang } from '@/i18n';

const group = (n: number) => Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

/** 12500 -> "12 500 DA" (or "12 500 د.ج" in Arabic). */
export function formatDA(amount: number, lang: Lang = 'fr'): string {
  return `${group(amount)} ${lang === 'ar' ? 'د.ج' : 'DA'}`;
}

export function formatDate(iso: string, lang: Lang, withTime = false): string {
  const d = new Date(iso.includes('T') ? iso : `${iso.replace(' ', 'T')}Z`);
  const locale = lang === 'ar' ? 'ar-DZ-u-nu-latn' : lang === 'en' ? 'en-GB' : 'fr-FR';
  return d.toLocaleDateString(locale, {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
  });
}

export function cx(...classes: (string | false | null | undefined)[]): string {
  return classes.filter(Boolean).join(' ');
}

/** First name for greetings, skipping titles such as "Dr" or "Pr" ("Dr Amina Benali" -> "Amina"). */
export function firstName(fullName: string): string {
  const parts = fullName.trim().split(/\s+/);
  const rest = parts.filter((p, i) => i > 0 || !/^(dr|pr|docteur|professeur|mr|mme|m|mlle|د)\.?$/i.test(p));
  return rest[0] ?? parts[0] ?? '';
}
