import { Module } from '@nestjs/common';
import { ContentController } from './content.controller.js';
import { SitemapController } from './sitemap.controller.js';

@Module({ controllers: [ContentController, SitemapController] })
export class ContentModule {}
