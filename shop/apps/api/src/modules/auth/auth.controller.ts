import { Body, Controller, Get, HttpCode, Patch, Post, Req, UseGuards } from '@nestjs/common';
import type { Request } from 'express';
import { clientIp, siteUrl } from '../../common/request.js';
import { AuthGuard, CurrentUser } from '../../common/auth/guards.js';
import type { AuthUser } from '../../common/auth/jwt.service.js';
import { ZodPipe } from '../../common/zod.pipe.js';
import { AuthService } from './auth.service.js';
import {
  forgotSchema,
  resetSchema,
  verifyCodeSchema,
  type ForgotDto,
  type ResetDto,
  type VerifyCodeDto,
  loginSchema,
  passwordSchema,
  profileSchema,
  registerSchema,
  type LoginDto,
  type PasswordDto,
  type ProfileDto,
  type RegisterDto,
} from './auth.schemas.js';

@Controller('auth')
export class AuthController {
  constructor(private readonly auth: AuthService) {}

  @Post('register')
  register(@Body(new ZodPipe(registerSchema)) dto: RegisterDto) {
    return this.auth.register(dto);
  }

  @Post('login')
  @HttpCode(200)
  login(@Body(new ZodPipe(loginSchema)) dto: LoginDto, @Req() req: Request) {
    return this.auth.login(dto, clientIp(req));
  }

  @Post('forgot-password')
  @HttpCode(200)
  forgot(@Body(new ZodPipe(forgotSchema)) dto: ForgotDto, @Req() req: Request) {
    return this.auth.forgotPassword(dto, clientIp(req), siteUrl(req));
  }

  @Post('verify-reset-code')
  @HttpCode(200)
  verifyCode(@Body(new ZodPipe(verifyCodeSchema)) dto: VerifyCodeDto) {
    return this.auth.verifyResetCode(dto);
  }

  @Post('reset-password')
  @HttpCode(200)
  reset(@Body(new ZodPipe(resetSchema)) dto: ResetDto, @Req() req: Request) {
    return this.auth.resetPassword(dto, siteUrl(req));
  }

  @Get('me')
  @UseGuards(AuthGuard)
  me(@CurrentUser() user: AuthUser) {
    return this.auth.me(user.id);
  }

  @Patch('me')
  @UseGuards(AuthGuard)
  update(@CurrentUser() user: AuthUser, @Body(new ZodPipe(profileSchema)) dto: ProfileDto) {
    return this.auth.updateProfile(user.id, dto);
  }

  @Post('change-password')
  @HttpCode(200)
  @UseGuards(AuthGuard)
  changePassword(@CurrentUser() user: AuthUser, @Body(new ZodPipe(passwordSchema)) dto: PasswordDto, @Req() req: Request) {
    return this.auth.changePassword(user.id, dto, siteUrl(req));
  }
}
