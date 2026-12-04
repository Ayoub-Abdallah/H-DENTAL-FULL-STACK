import { Injectable } from '@nestjs/common';
import { DbService } from './db.service.js';

export const PUBLIC_SETTINGS = [
  'shipping_fee',
  'free_shipping_threshold',
  'international_shipping_fee',
  'contact_phone',
  'contact_email',
  'contact_address',
  'bank_details',
  'facebook_url',
  'instagram_url',
  'youtube_url',
] as const;

@Injectable()
export class SettingsService {
  constructor(private readonly db: DbService) {}

  async all(): Promise<Record<string, string>> {
    const rows = await this.db.all<{ key: string; value: string }>('SELECT key, value FROM settings');
    return Object.fromEntries(rows.map((r) => [r.key, r.value]));
  }

  async number(key: string, fallback: number): Promise<number> {
    const row = await this.db.first<{ value: string }>('SELECT value FROM settings WHERE key = ?', [key]);
    const n = Number(row?.value);
    return Number.isFinite(n) ? n : fallback;
  }

  async update(values: Record<string, string>): Promise<void> {
    await this.db.batch(
      Object.entries(values).map(([k, v]) =>
        this.db.prepare(
          'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
          [k, v],
        ),
      ),
    );
  }
}
