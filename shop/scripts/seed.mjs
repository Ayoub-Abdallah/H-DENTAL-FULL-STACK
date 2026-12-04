#!/usr/bin/env node
// Seeds D1 (catalog + admin account) and uploads catalog images to R2.
//   node scripts/seed.mjs --local    -> local Miniflare D1/R2 used by `wrangler dev`
//   node scripts/seed.mjs --remote   -> your Cloudflare account
// Env: ADMIN_EMAIL (default admin@hdentalproducts.dz), ADMIN_PASSWORD (default HDental2026!), SKIP_IMAGES=1,
//      ADMIN_ONLY=1 (only create the admin account, no demo catalog),
//      ADMIN_RESET_PASSWORD=1 (if the admin already exists, set its password to ADMIN_PASSWORD and sign out its sessions),
//      DEMO_RATINGS=1 (local demos only: fills in the mockup's star ratings and review counts;
//      without it products start with no ratings, so the live shop never shows reviews nobody wrote)
import { execFileSync } from 'node:child_process';
import { pbkdf2Sync, randomBytes } from 'node:crypto';
import { mkdirSync, readdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { brands, categories, products } from './seed-data.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const target = process.argv.includes('--remote') ? '--remote' : '--local';
const DB = 'hdental-db';
const BUCKET = 'hdental-media';

const wrangler = (args) =>
  execFileSync(process.execPath, [join(root, 'node_modules/wrangler/bin/wrangler.js'), ...args],
    { cwd: root, stdio: ['ignore', 'pipe', 'inherit'], encoding: 'utf8' });

const q = (v) => (v === null || v === undefined ? 'NULL' : typeof v === 'number' ? String(v) : `'${String(v).replace(/'/g, "''")}'`);

// Same format as apps/api/src/common/auth/password.ts
function hashPassword(password) {
  const salt = randomBytes(16);
  const hash = pbkdf2Sync(password, salt, 100_000, 32, 'sha256');
  return `pbkdf2$100000$${salt.toString('base64')}$${hash.toString('base64')}`;
}

const adminOnly = process.env.ADMIN_ONLY === '1';

// 1. Images -> R2
if (!process.env.SKIP_IMAGES && !adminOnly) {
  const dir = join(root, 'scripts/seed-assets');
  for (const file of readdirSync(dir)) {
    process.stdout.write(`R2 ${target} catalog/${file}\n`);
    wrangler(['r2', 'object', 'put', `${BUCKET}/catalog/${file}`, '--file', join(dir, file), '--content-type', 'image/webp',
      '--cache-control', 'public, max-age=31536000, immutable', target]);
  }
}

// 2. SQL
const sql = [];
if (!adminOnly) {
  categories.forEach((c, i) => {
    sql.push(`INSERT INTO categories (slug, name_fr, name_ar, name_en, description_fr, description_ar, description_en, image_key, sort_order)
  VALUES (${[c.slug, c.name.fr, c.name.ar, c.name.en, c.description.fr, c.description.ar, c.description.en, `catalog/${c.image}`, i + 1].map(q).join(', ')})
  ON CONFLICT(slug) DO NOTHING;`);
  });
  brands.forEach((b, i) => {
    sql.push(`INSERT INTO brands (slug, name, country, website, sort_order)
  VALUES (${[b.slug, b.name, b.country, b.website, i + 1].map(q).join(', ')}) ON CONFLICT(slug) DO NOTHING;`);
  });
  products.forEach((p, i) => {
    const ago = products.length - i; // stagger created_at so "newest" sorting is meaningful
    sql.push(`INSERT INTO products (slug, sku, category_id, brand_id, name_fr, name_ar, name_en, short_fr, short_ar, short_en,
    description_fr, description_ar, description_en, specs, price, compare_at_price, stock, unit, image_key, badge, is_featured,
    rating, review_count, sales_count, created_at)
  VALUES (${[
      p.slug,
      p.sku,
    ].map(q).join(', ')},
    (SELECT id FROM categories WHERE slug = ${q(p.category)}),
    ${p.brand ? `(SELECT id FROM brands WHERE slug = ${q(p.brand)})` : 'NULL'},
    ${[
      p.name.fr, p.name.ar, p.name.en,
      p.short.fr, p.short.ar, p.short.en,
      p.description.fr, p.description.ar, p.description.en,
      JSON.stringify(p.specs ?? []),
      p.price, p.compareAt ?? null, p.stock, p.unit ?? null, `catalog/${p.image}`, p.badge ?? null, p.featured ? (100 - i) : 0,
      ...(process.env.DEMO_RATINGS === '1' ? [p.rating, p.reviews, p.sales ?? 0] : [0, 0, 0]),
    ].map(q).join(', ')}, datetime('now', '-${ago} days'))
  ON CONFLICT(slug) DO NOTHING;`);
  });

}

const adminEmail = (process.env.ADMIN_EMAIL || 'admin@hdentalproducts.dz').toLowerCase();
const adminPassword = process.env.ADMIN_PASSWORD || 'HDental2026!';
sql.push(`INSERT INTO users (email, password_hash, full_name, role, company)
VALUES (${q(adminEmail)}, ${q(hashPassword(adminPassword))}, 'Administrateur H Dental', 'admin', 'H Dental Products')
${process.env.ADMIN_RESET_PASSWORD === '1'
    ? `ON CONFLICT(email) DO UPDATE SET password_hash = excluded.password_hash, role = 'admin', is_active = 1,
  token_version = token_version + 1, updated_at = datetime('now');`
    : 'ON CONFLICT(email) DO NOTHING;'}`);

const tmp = join(root, 'scripts/.seed');
mkdirSync(tmp, { recursive: true });
const file = join(tmp, 'seed.sql');
writeFileSync(file, sql.join('\n\n') + '\n');
process.stdout.write(`D1 ${target} executing ${sql.length} statements...\n`);
wrangler(['d1', 'execute', DB, '--file', file, target, '--yes']);

process.stdout.write(`\nSeed complete.\nAdmin login: ${adminEmail}\nAdmin password: ${adminPassword}\n` +
  (process.env.ADMIN_RESET_PASSWORD === '1' ? '(Password set, even if this admin already existed.)\n' : '(If this admin already existed, its password was left unchanged.)\n'));
