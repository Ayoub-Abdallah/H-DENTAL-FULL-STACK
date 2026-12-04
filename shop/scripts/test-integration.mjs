// End-to-end checks of the POS integration API against a running Worker.
//   npm run dev            (in another terminal, with POS_API_KEY in .dev.vars)
//   node scripts/test-integration.mjs [baseUrl]
// Reads POS_API_KEY from .dev.vars (or the environment). Exits 1 on the first failure.
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const base = (process.argv[2] || process.env.BASE_URL || 'http://localhost:8787').replace(/\/$/, '');

function devVar(name) {
  if (process.env[name]) return process.env[name];
  try {
    const line = readFileSync(join(root, '.dev.vars'), 'utf8').split('\n').find((l) => l.startsWith(`${name}=`));
    return line ? line.slice(name.length + 1).trim() : '';
  } catch {
    return '';
  }
}

const key = devVar('POS_API_KEY');
let passed = 0;

function assert(condition, message) {
  if (!condition) {
    console.error(`✗ ${message}`);
    process.exit(1);
  }
  passed++;
  console.log(`✓ ${message}`);
}

async function call(path, { method = 'GET', body, auth = true, token = key } = {}) {
  const res = await fetch(`${base}${path}`, {
    method,
    headers: { 'Content-Type': 'application/json', ...(auth ? { Authorization: `Bearer ${token}` } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  let json = null;
  try {
    json = await res.json();
  } catch {}
  return { status: res.status, json };
}

async function waitForServer() {
  for (let i = 0; i < 60; i++) {
    try {
      const res = await fetch(`${base}/api/categories`);
      if (res.status < 500) return;
    } catch {}
    await new Promise((r) => setTimeout(r, 1000));
  }
  console.error(`Server not reachable at ${base}`);
  process.exit(1);
}

await waitForServer();
assert(key.length >= 24, 'POS_API_KEY is configured (24+ characters)');

// Auth
assert((await call('/api/integration/ping', { auth: false })).status === 401, 'ping without key is rejected (401)');
assert((await call('/api/integration/ping', { token: 'x'.repeat(48) })).status === 401, 'ping with a wrong key is rejected (401)');
const ping = await call('/api/integration/ping');
assert(ping.status === 200 && ping.json.ok === true, 'ping with the key succeeds');

// Products
const products = await call('/api/integration/products');
assert(products.status === 200 && Array.isArray(products.json) && products.json.length > 0, 'products list returns the catalog with SKUs');
const sample = products.json.find((p) => p.active && p.stock >= 3) || products.json[0];

// Place a real order through the public checkout
const catalog = await call(`/api/products?q=${encodeURIComponent(sample.name.split(' ')[0])}&limit=50`, { auth: false });
const listed = (catalog.json?.items || catalog.json?.data || []).find((p) => p.sku === sample.sku);
assert(Boolean(listed), `public catalog exposes ${sample.sku}`);
const since = new Date(Date.now() - 60_000).toISOString().slice(0, 19).replace('T', ' ');
const placed = await call('/api/orders', {
  method: 'POST',
  auth: false,
  body: {
    items: [{ productId: listed.id, quantity: 2 }],
    customer: { fullName: 'Dr. Test Intégration', phone: '0550 12 34 56', email: 'integration@example.com' },
    shipping: { country: 'DZ', wilaya: 'Alger', commune: 'Hydra', address: '12 rue des Tests' },
    paymentMethod: 'cod',
    locale: 'fr',
  },
});
assert(placed.status === 201 || placed.status === 200, `checkout creates an order (${placed.json?.number ?? placed.status})`);
const number = placed.json.number;

// Pull orders
const feed = await call(`/api/integration/orders?updated_since=${encodeURIComponent(since)}&limit=50`);
const pulled = feed.json?.data?.find((o) => o.number === number);
assert(feed.status === 200 && Boolean(pulled), 'the new order appears in the integration feed');
assert(pulled.items.length === 1 && pulled.items[0].sku === sample.sku && pulled.items[0].quantity === 2, 'feed order carries SKU and quantity');
assert(typeof feed.json.nextCursor === 'string' && feed.json.nextCursor.length >= 19, 'feed returns a cursor');

// Status update from the POS
const confirmed = await call(`/api/integration/orders/${number}/status`, { method: 'POST', body: { status: 'confirmed', note: 'Confirmée par le POS', notify: false } });
assert(confirmed.status === 200 && confirmed.json.status === 'confirmed', 'POS can confirm the order');
const invalid = await call(`/api/integration/orders/${number}/status`, { method: 'POST', body: { status: 'teleported' } });
assert(invalid.status === 400, 'an unknown status is rejected (400)');
const missing = await call('/api/integration/orders/HD-000000-00000/status', { method: 'POST', body: { status: 'confirmed' } });
assert(missing.status === 404, 'an unknown order number answers 404');

// Stock push
const stock = await call('/api/integration/stock', { method: 'POST', body: { items: [{ sku: sample.sku, stock: 77, price: sample.price }, { sku: 'NOT-A-SKU', stock: 1 }] } });
assert(stock.status === 200 && stock.json.updated === 1 && stock.json.unknown.includes('NOT-A-SKU'), 'stock push updates known SKUs and reports unknown ones');
const after = (await call('/api/integration/products')).json.find((p) => p.sku === sample.sku);
assert(after.stock === 77, 'product stock now matches the POS');
const negative = await call('/api/integration/stock', { method: 'POST', body: { items: [{ sku: sample.sku, stock: -5 }] } });
assert(negative.status === 400, 'negative stock is rejected (400)');

// Cancel returns stock on the web side
const cancelled = await call(`/api/integration/orders/${number}/status`, { method: 'POST', body: { status: 'cancelled', notify: false } });
const restocked = (await call('/api/integration/products')).json.find((p) => p.sku === sample.sku);
assert(cancelled.json.status === 'cancelled' && restocked.stock === 79, 'cancelling from the POS returns the 2 units to web stock');

console.log(`\nAll ${passed} integration checks passed.`);
