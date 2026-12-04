import {
  CanActivate,
  createParamDecorator,
  ExecutionContext,
  ForbiddenException,
  Injectable,
  UnauthorizedException,
} from '@nestjs/common';
import type { Request } from 'express';
import { DbService } from '../db.service.js';
import { AuthUser, JwtService } from './jwt.service.js';

type AuthedRequest = Request & { user?: AuthUser };

async function resolveUser(req: AuthedRequest, jwt: JwtService, db: DbService): Promise<AuthUser | null> {
  const header = req.headers.authorization ?? '';
  const token = header.startsWith('Bearer ') ? header.slice(7) : '';
  if (!token) return null;
  const claims = await jwt.verify(token);
  if (!claims) return null;
  // Re-read the role so a demoted or disabled account loses access immediately.
  const row = await db.first<{ id: number; email: string; role: 'customer' | 'admin'; full_name: string; is_active: number; token_version: number }>(
    'SELECT id, email, role, full_name, is_active, token_version FROM users WHERE id = ?',
    [claims.id],
  );
  // A password change or reset bumps token_version, which signs out every older session.
  if (!row || !row.is_active || (row.token_version ?? 0) !== (claims.tv ?? 0)) return null;
  return { id: row.id, email: row.email, role: row.role, name: row.full_name, tv: row.token_version };
}

@Injectable()
export class AuthGuard implements CanActivate {
  constructor(private readonly jwt: JwtService, private readonly db: DbService) {}
  async canActivate(ctx: ExecutionContext): Promise<boolean> {
    const req = ctx.switchToHttp().getRequest<AuthedRequest>();
    const user = await resolveUser(req, this.jwt, this.db);
    if (!user) throw new UnauthorizedException({ code: 'UNAUTHORIZED', message: 'Authentication required' });
    req.user = user;
    return true;
  }
}

/** Attaches the user when a valid token is present, never rejects. */
@Injectable()
export class OptionalAuthGuard implements CanActivate {
  constructor(private readonly jwt: JwtService, private readonly db: DbService) {}
  async canActivate(ctx: ExecutionContext): Promise<boolean> {
    const req = ctx.switchToHttp().getRequest<AuthedRequest>();
    req.user = (await resolveUser(req, this.jwt, this.db)) ?? undefined;
    return true;
  }
}

@Injectable()
export class AdminGuard implements CanActivate {
  constructor(private readonly jwt: JwtService, private readonly db: DbService) {}
  async canActivate(ctx: ExecutionContext): Promise<boolean> {
    const req = ctx.switchToHttp().getRequest<AuthedRequest>();
    const user = await resolveUser(req, this.jwt, this.db);
    if (!user) throw new UnauthorizedException({ code: 'UNAUTHORIZED', message: 'Authentication required' });
    if (user.role !== 'admin') throw new ForbiddenException({ code: 'FORBIDDEN', message: 'Admin access required' });
    req.user = user;
    return true;
  }
}

export const CurrentUser = createParamDecorator(
  (_data: unknown, ctx: ExecutionContext): AuthUser | undefined => ctx.switchToHttp().getRequest<AuthedRequest>().user,
);
