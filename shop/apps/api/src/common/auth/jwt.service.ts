import { Injectable } from '@nestjs/common';
import { env } from 'cloudflare:workers';
import { SignJWT, jwtVerify } from 'jose';

export interface AuthUser {
  id: number;
  email: string;
  role: 'customer' | 'admin';
  name: string;
  /** users.token_version when the token was signed; a password change bumps it and revokes older tokens. */
  tv?: number;
}

const TTL = '30d';

@Injectable()
export class JwtService {
  private get key() {
    const secret = env.JWT_SECRET ?? '';
    // Refuse to sign or verify with a missing, short or placeholder secret: anyone could forge admin tokens.
    if (secret.length < 32 || secret.startsWith('change-me')) {
      throw new Error('JWT_SECRET is missing or too weak: set a random string of at least 32 characters');
    }
    return new TextEncoder().encode(secret);
  }

  sign(user: AuthUser): Promise<string> {
    return new SignJWT({ email: user.email, role: user.role, name: user.name, tv: user.tv ?? 0 })
      .setProtectedHeader({ alg: 'HS256' })
      .setSubject(String(user.id))
      .setIssuedAt()
      .setExpirationTime(TTL)
      .sign(this.key);
  }

  async verify(token: string): Promise<AuthUser | null> {
    try {
      const { payload } = await jwtVerify(token, this.key, { algorithms: ['HS256'] });
      return {
        id: Number(payload.sub),
        email: String(payload.email),
        role: payload.role === 'admin' ? 'admin' : 'customer',
        name: String(payload.name ?? ''),
        tv: Number(payload.tv ?? 0),
      };
    } catch {
      return null;
    }
  }
}
