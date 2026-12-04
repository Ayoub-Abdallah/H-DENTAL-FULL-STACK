import { BadRequestException, Injectable } from '@nestjs/common';
import { env } from 'cloudflare:workers';

export const ALLOWED_TYPES: Record<string, string> = {
  'image/jpeg': 'jpg',
  'image/png': 'png',
  'image/webp': 'webp',
  'image/avif': 'avif',
  'image/gif': 'gif',
  'image/svg+xml': 'svg',
};
export const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

@Injectable()
export class MediaService {
  get bucket(): R2Bucket {
    return env.MEDIA;
  }

  get(key: string) {
    return this.bucket.get(key);
  }

  async put(folder: string, contentType: string, body: Uint8Array): Promise<string> {
    const ext = ALLOWED_TYPES[contentType];
    if (!ext) throw new BadRequestException({ code: 'UNSUPPORTED_TYPE', message: 'Unsupported image type' });
    if (!body.byteLength) throw new BadRequestException({ code: 'EMPTY_FILE', message: 'Empty file' });
    if (body.byteLength > MAX_UPLOAD_BYTES) throw new BadRequestException({ code: 'FILE_TOO_LARGE', message: 'Max 8 MB' });
    const safeFolder = folder.replace(/[^a-z0-9-]/gi, '').toLowerCase() || 'uploads';
    const key = `${safeFolder}/${Date.now().toString(36)}-${crypto.randomUUID().slice(0, 8)}.${ext}`;
    await this.bucket.put(key, body, { httpMetadata: { contentType, cacheControl: 'public, max-age=31536000, immutable' } });
    return key;
  }

  async delete(key: string) {
    await this.bucket.delete(key);
  }
}
