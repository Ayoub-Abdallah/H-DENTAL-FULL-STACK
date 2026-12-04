import { Controller, Get, NotFoundException, Req, Res } from '@nestjs/common';
import type { Request, Response } from 'express';
import { MediaService } from './media.service.js';

@Controller('media')
export class MediaController {
  constructor(private readonly media: MediaService) {}

  /** Streams an object from R2: GET /api/media/<key...> */
  @Get('*path')
  async get(@Req() req: Request, @Res() res: Response) {
    const key = decodeURIComponent(req.path.replace(/^\/api\/media\//, ''));
    if (!key || key.includes('..')) throw new NotFoundException();
    const object = await this.media.get(key);
    if (!object) throw new NotFoundException({ code: 'MEDIA_NOT_FOUND', message: 'File not found' });
    const etag = object.httpEtag;
    if (req.headers['if-none-match'] === etag) {
      res.status(304).end();
      return;
    }
    res.setHeader('Content-Type', object.httpMetadata?.contentType ?? 'application/octet-stream');
    res.setHeader('Cache-Control', object.httpMetadata?.cacheControl ?? 'public, max-age=86400');
    res.setHeader('ETag', etag);
    res.setHeader('Content-Length', String(object.size));
    res.end(Buffer.from(await object.arrayBuffer()));
  }
}
