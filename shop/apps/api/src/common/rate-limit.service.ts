import { HttpException, HttpStatus, Injectable } from '@nestjs/common';
import { DbService } from './db.service.js';

/** Sliding-window counters stored in D1. Good enough for login and reset abuse; not meant for high-volume traffic. */
@Injectable()
export class RateLimitService {
  constructor(private readonly db: DbService) {}

  async count(key: string, windowSeconds: number): Promise<number> {
    const since = Math.floor(Date.now() / 1000) - windowSeconds;
    const row = await this.db.first<{ n: number }>('SELECT COUNT(*) AS n FROM rate_limits WHERE key = ? AND created_at > ?', [key, since]);
    return row?.n ?? 0;
  }

  async hit(key: string): Promise<void> {
    const now = Math.floor(Date.now() / 1000);
    await this.db.run('INSERT INTO rate_limits (key, created_at) VALUES (?, ?)', [key, now]);
    // Opportunistic cleanup keeps the table small without a cron job.
    if (Math.random() < 0.02) await this.db.run('DELETE FROM rate_limits WHERE created_at < ?', [now - 86_400]);
  }

  async clear(key: string): Promise<void> {
    await this.db.run('DELETE FROM rate_limits WHERE key = ?', [key]);
  }

  /** Throws 429 when `key` already reached `limit` hits inside the window. */
  async assert(key: string, limit: number, windowSeconds: number): Promise<void> {
    if ((await this.count(key, windowSeconds)) >= limit) {
      throw new HttpException(
        { code: 'TOO_MANY_ATTEMPTS', message: 'Too many attempts, please try again in a few minutes' },
        HttpStatus.TOO_MANY_REQUESTS,
      );
    }
  }
}
