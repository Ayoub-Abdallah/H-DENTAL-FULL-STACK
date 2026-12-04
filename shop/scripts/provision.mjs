#!/usr/bin/env node
// Creates the Cloudflare resources the Worker needs, if they don't exist yet, and points wrangler.jsonc at them.
//   - D1 database "hdental-db"  -> writes its id into wrangler.jsonc (d1_databases[0].database_id)
//   - R2 bucket "hdental-media"
// Safe to run any number of times. Needs `wrangler login`, or CLOUDFLARE_API_TOKEN + CLOUDFLARE_ACCOUNT_ID (CI).
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const DB = 'hdental-db';
const BUCKET = 'hdental-media';

const wrangler = (args) =>
  execFileSync(process.execPath, [join(root, 'node_modules/wrangler/bin/wrangler.js'), ...args],
    { cwd: root, stdio: ['ignore', 'pipe', 'pipe'], encoding: 'utf8' });

function d1Id() {
  const list = JSON.parse(wrangler(['d1', 'list', '--json']));
  return list.find((d) => d.name === DB)?.uuid ?? null;
}

// 1. D1
let id = d1Id();
if (!id) {
  console.log(`Creating D1 database ${DB}...`);
  wrangler(['d1', 'create', DB]);
  id = d1Id();
  if (!id) throw new Error(`D1 database ${DB} was created but could not be found`);
} else {
  console.log(`D1 database ${DB} exists (${id})`);
}
const configPath = join(root, 'wrangler.jsonc');
const config = readFileSync(configPath, 'utf8');
const updated = config.replace(/("database_id"\s*:\s*")[^"]*(")/, `$1${id}$2`);
if (updated !== config) {
  writeFileSync(configPath, updated);
  console.log('wrangler.jsonc: database_id updated');
}

// 2. R2
const buckets = wrangler(['r2', 'bucket', 'list']);
if (new RegExp(`(^|\\s)${BUCKET}(\\s|$)`, 'm').test(buckets)) {
  console.log(`R2 bucket ${BUCKET} exists`);
} else {
  console.log(`Creating R2 bucket ${BUCKET}...`);
  try {
    wrangler(['r2', 'bucket', 'create', BUCKET]);
  } catch (err) {
    const msg = String(err.stderr || err.message);
    if (/10042|enable R2|R2 is not enabled/i.test(msg)) {
      throw new Error('R2 is not enabled on this Cloudflare account yet: open dash.cloudflare.com > R2, enable it once, then run again.');
    }
    throw err;
  }
}
console.log('Cloudflare resources ready.');
