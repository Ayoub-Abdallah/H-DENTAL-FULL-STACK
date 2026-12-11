declare module 'cloudflare:node' {
  export function httpServerHandler(options: { port: number }): ExportedHandler;
}

interface AppEnv {
  DB: D1Database;
  MEDIA: R2Bucket;
  ASSETS: Fetcher;
  JWT_SECRET: string;
  APP_NAME: string;
  CORS_ORIGIN: string;
  /** Public URL of the shop, used in e-mail links (e.g. https://hdentalproducts.dz). Optional. */
  APP_URL?: string;
  /** Sender, e.g. "H Dental Products <no-reply@hdentalproducts.dz>". Required to send real e-mails. */
  MAIL_FROM?: string;
  /** Force a provider: cloudflare | resend | brevo | console. Auto-detected when unset. */
  MAIL_PROVIDER?: string;
  /** Cloudflare Email Service binding (send_email in wrangler.jsonc). */
  EMAIL?: SendEmail;
  RESEND_API_KEY?: string;
  BREVO_API_KEY?: string;
  /** Shared secret with the H Dental POS (min. 24 chars). Enables /api/integration/*. */
  POS_API_KEY?: string;
  /** POS endpoint receiving order webhooks, e.g. https://pos.example.dz/api/hdental/public/webshop/webhook. Optional. */
  POS_WEBHOOK_URL?: string;
  /** Local end-to-end tests only: replaces the Gemini API with a scripted model. Never set in production. */
  GEMINI_BASE_URL?: string;
  /** Local end-to-end tests only: replaces the WhatsApp Cloud API with a fake one. Never set in production. */
  WHATSAPP_GRAPH_URL?: string;
  /** Local end-to-end tests only: multiplies the chat rate limits. Never set in production. */
  CHAT_RATE_MULTIPLIER?: string;
}

// Types `import { env } from 'cloudflare:workers'`.
declare namespace Cloudflare {
  interface Env extends AppEnv {}
}
