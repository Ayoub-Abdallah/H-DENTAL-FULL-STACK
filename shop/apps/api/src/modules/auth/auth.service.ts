import {
  BadRequestException,
  ConflictException,
  Injectable,
  NotFoundException,
  ServiceUnavailableException,
  UnauthorizedException,
} from '@nestjs/common';
import { env } from 'cloudflare:workers';
import { DbService } from '../../common/db.service.js';
import { JwtService } from '../../common/auth/jwt.service.js';
import { hashPassword, verifyPassword } from '../../common/auth/password.js';
import { MailService } from '../../common/mail/mail.service.js';
import { NotifierService } from '../../common/mail/notifier.service.js';
import { resetCodeEmail } from '../../common/mail/templates.js';
import { RateLimitService } from '../../common/rate-limit.service.js';
import type { Locale } from '../../common/util.js';
import type { ForgotDto, LoginDto, PasswordDto, ProfileDto, RegisterDto, ResetDto, VerifyCodeDto } from './auth.schemas.js';

const RESET_TTL_MINUTES = 15;
const RESET_MAX_ATTEMPTS = 5;
const LOGIN_WINDOW = 15 * 60;

async function sha256(input: string): Promise<string> {
  const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(input));
  return [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('');
}

/** Codes are stored hashed and peppered with the server secret, so a database leak does not reveal them. */
const hashCode = (userId: number, code: string) => sha256(`${userId}:${code}:${env.JWT_SECRET}`);

function sixDigits(): string {
  return String(crypto.getRandomValues(new Uint32Array(1))[0] % 1_000_000).padStart(6, '0');
}

const PUBLIC_COLUMNS = 'id, email, full_name, phone, company, role, wilaya, commune, address, created_at';

export interface PublicUser {
  id: number;
  email: string;
  fullName: string;
  phone: string | null;
  company: string | null;
  role: 'customer' | 'admin';
  wilaya: string | null;
  commune: string | null;
  address: string | null;
  createdAt: string;
}

export function toPublicUser(r: any): PublicUser {
  return {
    id: r.id,
    email: r.email,
    fullName: r.full_name,
    phone: r.phone,
    company: r.company,
    role: r.role,
    wilaya: r.wilaya,
    commune: r.commune,
    address: r.address,
    createdAt: r.created_at,
  };
}

@Injectable()
export class AuthService {
  constructor(
    private readonly db: DbService,
    private readonly jwt: JwtService,
    private readonly mail: MailService,
    private readonly notifier: NotifierService,
    private readonly limits: RateLimitService,
  ) {}

  async register(dto: RegisterDto) {
    const exists = await this.db.first('SELECT id FROM users WHERE email = ?', [dto.email]);
    if (exists) throw new ConflictException({ code: 'EMAIL_TAKEN', message: 'An account already exists with this email' });
    const id = await this.db.insert(
      'INSERT INTO users (email, password_hash, full_name, phone, company) VALUES (?, ?, ?, ?, ?)',
      [dto.email, await hashPassword(dto.password), dto.fullName, dto.phone || null, dto.company || null],
    );
    return this.session(id);
  }

  async login(dto: LoginDto, ip: string) {
    // Brute-force guard: 8 failures per account or 30 per IP within 15 minutes locks further tries for a while.
    await this.limits.assert(`login:${dto.email}`, 8, LOGIN_WINDOW);
    await this.limits.assert(`login-ip:${ip}`, 30, LOGIN_WINDOW);
    const row = await this.db.first<{ id: number; password_hash: string; is_active: number }>(
      'SELECT id, password_hash, is_active FROM users WHERE email = ?',
      [dto.email],
    );
    if (!row || !row.is_active || !(await verifyPassword(dto.password, row.password_hash))) {
      await Promise.all([this.limits.hit(`login:${dto.email}`), this.limits.hit(`login-ip:${ip}`)]);
      throw new UnauthorizedException({ code: 'INVALID_CREDENTIALS', message: 'Invalid email or password' });
    }
    await this.limits.clear(`login:${dto.email}`);
    return this.session(row.id);
  }

  /**
   * Step 1 of the reset: e-mails a 6-digit code. Always answers { ok: true } for unknown addresses too,
   * so the form cannot be used to find out who has an account.
   */
  async forgotPassword(dto: ForgotDto, ip: string, siteUrl: string) {
    if (!this.mail.available) {
      throw new ServiceUnavailableException({ code: 'EMAIL_UNAVAILABLE', message: 'Password reset by e-mail is not available' });
    }
    await this.limits.assert(`reset:${dto.email}`, 3, 15 * 60);
    await this.limits.assert(`reset-ip:${ip}`, 10, 60 * 60);
    await Promise.all([this.limits.hit(`reset:${dto.email}`), this.limits.hit(`reset-ip:${ip}`)]);

    const user = await this.db.first<{ id: number; full_name: string; email: string; is_active: number }>(
      'SELECT id, full_name, email, is_active FROM users WHERE email = ?',
      [dto.email],
    );
    if (!user || !user.is_active) return { ok: true };

    const code = sixDigits();
    await this.db.batch([
      // Only the newest code is valid.
      this.db.prepare("UPDATE password_resets SET used_at = datetime('now') WHERE user_id = ? AND used_at IS NULL", [user.id]),
      this.db.prepare(`INSERT INTO password_resets (user_id, code_hash, expires_at) VALUES (?, ?, datetime('now', '+${RESET_TTL_MINUTES} minutes'))`, [
        user.id,
        await hashCode(user.id, code),
      ]),
    ]);
    const brand = await this.notifier.brand(siteUrl);
    // Sent after the response so known and unknown addresses answer in the same time.
    this.mail.sendLater({ to: user.email, ...resetCodeEmail(dto.locale, brand, user.full_name, code, RESET_TTL_MINUTES) });
    return { ok: true };
  }

  /** Checks a code without using it up, so the form can move on to the new-password step. */
  async verifyResetCode(dto: VerifyCodeDto) {
    await this.checkCode(dto.email, dto.code);
    return { ok: true };
  }

  /** Step 2: sets the new password, signs out every other session and signs this browser in. */
  async resetPassword(dto: ResetDto, siteUrl: string) {
    const { userId } = await this.checkCode(dto.email, dto.code);
    await this.db.batch([
      this.db.prepare(
        "UPDATE users SET password_hash = ?, token_version = token_version + 1, updated_at = datetime('now') WHERE id = ?",
        [await hashPassword(dto.password), userId],
      ),
      this.db.prepare("UPDATE password_resets SET used_at = datetime('now') WHERE user_id = ? AND used_at IS NULL", [userId]),
    ]);
    await this.limits.clear(`login:${dto.email}`);
    const session = await this.session(userId);
    await this.notifier.passwordChanged(session.user.email, session.user.fullName, dto.locale, siteUrl);
    return session;
  }

  private async checkCode(email: string, code: string): Promise<{ userId: number }> {
    const invalid = (remaining?: number) =>
      new BadRequestException({
        code: remaining === 0 ? 'CODE_EXPIRED' : 'INVALID_CODE',
        message: remaining === 0 ? 'This code has expired, request a new one' : 'Invalid code',
        ...(remaining !== undefined ? { fields: { remaining } } : {}),
      });
    const row = await this.db.first<{ id: number; user_id: number; code_hash: string; attempts: number; expired: number }>(
      `SELECT r.id, r.user_id, r.code_hash, r.attempts, (r.expires_at < datetime('now')) AS expired
         FROM password_resets r JOIN users u ON u.id = r.user_id
        WHERE u.email = ? AND u.is_active = 1 AND r.used_at IS NULL
        ORDER BY r.id DESC LIMIT 1`,
      [email],
    );
    if (!row) throw invalid();
    if (row.expired || row.attempts >= RESET_MAX_ATTEMPTS) throw invalid(0);
    if ((await hashCode(row.user_id, code)) !== row.code_hash) {
      await this.db.run('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?', [row.id]);
      throw invalid(RESET_MAX_ATTEMPTS - row.attempts - 1);
    }
    return { userId: row.user_id };
  }

  async me(id: number): Promise<PublicUser> {
    const row = await this.db.first(`SELECT ${PUBLIC_COLUMNS} FROM users WHERE id = ?`, [id]);
    if (!row) throw new NotFoundException();
    return toPublicUser(row);
  }

  async updateProfile(id: number, dto: ProfileDto): Promise<PublicUser> {
    const map: Record<string, string> = {
      fullName: 'full_name',
      phone: 'phone',
      company: 'company',
      wilaya: 'wilaya',
      commune: 'commune',
      address: 'address',
    };
    const sets: string[] = [];
    const params: (string | null)[] = [];
    for (const [k, col] of Object.entries(map)) {
      const v = (dto as Record<string, string | undefined>)[k];
      if (v !== undefined) {
        sets.push(`${col} = ?`);
        params.push(v === '' ? null : v);
      }
    }
    if (sets.length) {
      await this.db.run(`UPDATE users SET ${sets.join(', ')}, updated_at = datetime('now') WHERE id = ?`, [...params, id]);
    }
    return this.me(id);
  }

  /** Changes the password, signs out every other session, and returns a fresh token for this one. */
  async changePassword(id: number, dto: PasswordDto, siteUrl: string) {
    const row = await this.db.first<{ password_hash: string }>('SELECT password_hash FROM users WHERE id = ?', [id]);
    if (!row || !(await verifyPassword(dto.currentPassword, row.password_hash))) {
      throw new BadRequestException({ code: 'WRONG_PASSWORD', message: 'Current password is incorrect' });
    }
    await this.db.run(
      "UPDATE users SET password_hash = ?, token_version = token_version + 1, updated_at = datetime('now') WHERE id = ?",
      [await hashPassword(dto.newPassword), id],
    );
    const session = await this.session(id);
    await this.notifier.passwordChanged(session.user.email, session.user.fullName, dto.locale as Locale, siteUrl);
    return { ok: true, token: session.token };
  }

  private async session(id: number) {
    const user = await this.me(id);
    const tv = await this.db.first<{ token_version: number }>('SELECT token_version FROM users WHERE id = ?', [id]);
    const token = await this.jwt.sign({ id: user.id, email: user.email, role: user.role, name: user.fullName, tv: tv?.token_version ?? 0 });
    return { token, user };
  }
}
