import 'reflect-metadata';
import { httpServerHandler } from 'cloudflare:node';
import { bootstrap, PORT } from './bootstrap.js';

const handler = httpServerHandler({ port: PORT });

// Nest boots once per isolate, on the first request, so cold starts stay inside the startup budget.
let ready: Promise<void> | null = null;

export default {
  async fetch(request: Request, env: AppEnv, ctx: ExecutionContext): Promise<Response> {
    ready ??= bootstrap().catch((err) => {
      ready = null;
      throw err;
    });
    await ready;
    return handler.fetch!(request as any, env, ctx);
  },
} satisfies ExportedHandler<AppEnv>;
