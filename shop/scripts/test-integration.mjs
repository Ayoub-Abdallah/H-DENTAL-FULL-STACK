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

// ---------- Catalogue published by the POS ----------
const run = Date.now().toString(36).toUpperCase();
const catRef = `pos-cat-test-${run}`;
const sku = `POS-TEST-${run}`;

// Photo upload (1x1 transparent PNG)
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');
const uploadRes = await fetch(`${base}/api/integration/uploads`, { method: 'POST', headers: { 'Content-Type': 'image/png', Authorization: `Bearer ${key}` }, body: png });
const upload = await uploadRes.json();
assert(uploadRes.status === 201 || uploadRes.status === 200, 'POS can upload a product photo');
assert(/^products\//.test(upload.key), 'the upload returns an R2 key in products/');
const badUpload = await fetch(`${base}/api/integration/uploads`, { method: 'POST', headers: { 'Content-Type': 'application/pdf', Authorization: `Bearer ${key}` }, body: png });
assert(badUpload.status === 400, 'a non-image upload is rejected (400)');
const anonUpload = await fetch(`${base}/api/integration/uploads`, { method: 'POST', headers: { 'Content-Type': 'image/png' }, body: png });
assert(anonUpload.status === 401, 'uploads without the key are rejected (401)');

const published = await call('/api/integration/catalog', {
  method: 'POST',
  body: {
    categories: [{ ref: catRef, name: { fr: `Catégorie POS ${run}`, ar: 'فئة' }, sortOrder: 5 }],
    brands: [{ ref: `pos-brand-test-${run}`, name: `Marque POS ${run}`, country: 'DZ' }],
    products: [{
      sku, name: { fr: `Produit POS ${run}` }, short: { fr: 'Résumé court' }, description: { fr: 'Description complète' },
      categoryRef: catRef, brandRef: `pos-brand-test-${run}`, price: 1500, compareAtPrice: 1800, stock: 12,
      unit: 'boîte', badge: 'new', featured: true, active: true, images: [upload.key],
    }],
  },
});
assert(published.status === 200 && published.json.created === 1 && published.json.categories === 1 && published.json.brands === 1, 'POS publishes a category, a brand and a new product');

const listedNew = (await call(`/api/products?q=${encodeURIComponent(`Produit POS ${run}`)}&limit=5`, { auth: false })).json?.items?.find((p) => p.sku === sku);
assert(Boolean(listedNew), 'the published product is visible on the public catalogue');
assert(listedNew.price === 1500 && listedNew.stock === 12, 'price and stock come from the POS');
assert(listedNew.name.ar === `Produit POS ${run}` && listedNew.name.en === `Produit POS ${run}`, 'missing Arabic / English names fall back to French');
assert(listedNew.image === `/api/media/${upload.key}`, 'the uploaded photo is the product image');
const media = await fetch(`${base}${listedNew.image}`);
assert(media.status === 200 && (media.headers.get('content-type') || '').startsWith('image/png'), 'the photo is served from R2');
const categoryPage = (await call('/api/categories', { auth: false })).json;
const createdCategory = (Array.isArray(categoryPage) ? categoryPage : categoryPage.items || []).find((c) => c.name?.fr === `Catégorie POS ${run}`);
assert(Boolean(createdCategory) && createdCategory.name.ar === 'فئة', 'the POS category is online with its Arabic name');

// Update: rename, keep the Arabic name of the category, unpublish the product
const renamed = await call('/api/integration/catalog', {
  method: 'POST',
  body: {
    categories: [{ ref: catRef, name: { fr: `Catégorie POS renommée ${run}` } }],
    products: [{ sku, name: { fr: `Produit POS modifié ${run}`, ar: 'منتج' }, categoryRef: catRef, price: 1600, stock: 3, active: true }],
  },
});
assert(renamed.status === 200 && renamed.json.updated === 1 && renamed.json.created === 0, 'publishing the same SKU again updates it');
const updated = (await call('/api/integration/products')).json.find((p) => p.sku === sku);
assert(updated.name === `Produit POS modifié ${run}` && updated.price === 1600 && updated.stock === 3 && updated.posManaged === true, 'name, price and stock follow the POS');
assert(updated.image === `/api/media/${upload.key}`, 'a publish without images keeps the photo online');
const cats = (await call('/api/categories', { auth: false })).json;
assert((Array.isArray(cats) ? cats : cats.items || []).some((c) => c.name?.fr === `Catégorie POS renommée ${run}`), 'renaming the POS category renames it online (no duplicate)');

const invalidCatalog = await call('/api/integration/catalog', { method: 'POST', body: { products: [{ sku, name: { fr: '' }, price: -1, stock: 1 }] } });
assert(invalidCatalog.status === 400, 'an invalid catalogue is rejected (400)');

const hidden = await call('/api/integration/catalog', { method: 'POST', body: { products: [{ sku, name: { fr: `Produit POS modifié ${run}` }, price: 1600, stock: 3, active: false }] } });
const gone = (await call(`/api/products?q=${encodeURIComponent(`Produit POS modifié ${run}`)}&limit=5`, { auth: false })).json?.items?.find((p) => p.sku === sku);
assert(hidden.status === 200 && !gone, 'unpublishing in the POS hides the product online');

// Hide-others only touches what the POS did not keep
const before = (await call('/api/integration/products')).json.filter((p) => p.active);
const keepSkus = before.map((p) => p.sku);
const noop = await call('/api/integration/catalog/hide-others', { method: 'POST', body: { keepSkus, hideEmptyCategories: false } });
assert(noop.status === 200 && noop.json.hidden === 0, 'hide-others keeps every product listed in keepSkus');

// Purge: only products the POS does not manage and that are not kept are deleted for good
const all = (await call('/api/integration/products')).json;
const keepAll = await call('/api/integration/catalog/purge-others', { method: 'POST', body: { keepSkus: all.map((p) => p.sku) } });
assert(keepAll.status === 200 && keepAll.json.products === 0, 'purge-others deletes nothing that is kept');
const demo = all.find((p) => !p.posManaged);
if (demo) {
  const purge = await call('/api/integration/catalog/purge-others', { method: 'POST', body: { keepSkus: all.filter((p) => p.sku !== demo.sku).map((p) => p.sku) } });
  const remaining = (await call('/api/integration/products')).json;
  assert(purge.status === 200 && purge.json.products === 1 && !remaining.some((p) => p.sku === demo.sku), `purge-others deletes a demo product for good (${demo.sku})`);
  assert(remaining.some((p) => p.sku === sku), 'purge-others never deletes a product managed by the POS');
} else {
  console.log('  (no demo product left to purge in this database)');
}

// Prices hidden on the shop from the POS
const settingsBefore = await call('/api/integration/shop-settings');
assert(settingsBefore.status === 200 && typeof settingsBefore.json.show_prices === 'boolean', 'the POS reads the shop settings');
const hide = await call('/api/integration/shop-settings', { method: 'POST', body: { show_prices: false } });
assert(hide.status === 200 && hide.json.show_prices === false, 'the POS hides the prices on the shop');
const publicSettings = await call('/api/settings', { auth: false });
assert(publicSettings.json.show_prices === '0', 'the storefront knows prices are hidden');
const noPrices = await call('/api/products?limit=5', { auth: false });
assert(noPrices.json.items.length > 0 && noPrices.json.items.every((p) => p.price === null && p.priceHidden === true), 'public products come without prices');
const maskedQuote = await call('/api/cart/quote', { method: 'POST', auth: false, body: { items: [{ productId: noPrices.json.items[0].id, quantity: 1 }], country: 'DZ' } });
assert(maskedQuote.status === 200 && maskedQuote.json.total === null, 'the cart quote hides the amounts');
const badLink = await call('/api/integration/shop-settings', { method: 'POST', body: { facebook_url: 'javascript:alert(1)' } });
assert(badLink.status === 400, 'only https links are accepted for social pages');
const show = await call('/api/integration/shop-settings', { method: 'POST', body: { show_prices: settingsBefore.json.show_prices } });
const withPrices = await call('/api/products?limit=5', { auth: false });
assert(show.status === 200 && (!settingsBefore.json.show_prices || withPrices.json.items.every((p) => typeof p.price === 'number')), 'prices come back when the POS shows them again');

// Clean up: the test category and brand stay hidden
const cleanup = await call('/api/integration/catalog', {
  method: 'POST',
  body: { categories: [{ ref: catRef, name: { fr: `Catégorie POS renommée ${run}` }, active: false }], brands: [{ ref: `pos-brand-test-${run}`, name: `Marque POS ${run}`, active: false }] },
});
assert(cleanup.status === 200, 'test category and brand are hidden again');

console.log(`\nAll ${passed} integration checks passed.`);
