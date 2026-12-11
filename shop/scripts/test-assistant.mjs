// End-to-end checks of the assistant hosted with the shop (site chat, WhatsApp, POS management API).
// Gemini and the WhatsApp Cloud API are replaced by fake servers started by this script, so the worker
// must run with the two test variables:
//   npx wrangler dev --var GEMINI_BASE_URL:http://127.0.0.1:8799/gemini --var WHATSAPP_GRAPH_URL:http://127.0.0.1:8799/graph
//   node scripts/test-assistant.mjs [baseUrl]
// Reads POS_API_KEY from .dev.vars (or the environment). Exits 1 on the first failure.
import { createHmac } from 'node:crypto';
import { createServer } from 'node:http';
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
const APP_SECRET = 'meta-app-secret-for-tests-0123';
const VERIFY_TOKEN = 'verify-token-for-tests';
let passed = 0;

function assert(condition, message) {
  if (!condition) {
    console.error(`✗ ${message}`);
    process.exit(1);
  }
  passed++;
  console.log(`✓ ${message}`);
}

// ---------- Fake Gemini + WhatsApp ----------
const RUN = Date.now().toString(36);
const script = []; // queued Gemini answers (arrays of parts)
const geminiRequests = [];
const whatsappSent = [];
const fake = createServer((req, res) => {
  let body = '';
  req.on('data', (c) => (body += c));
  req.on('end', () => {
    const json = body ? JSON.parse(body) : {};
    if (req.url.startsWith('/gemini/')) {
      geminiRequests.push(json);
      const parts = script.shift() ?? [{ text: 'Réponse par défaut du modèle de test.' }];
      res.writeHead(200, { 'Content-Type': 'application/json' });
      return res.end(JSON.stringify({ candidates: [{ content: { role: 'model', parts }, finishReason: 'STOP' }], usageMetadata: { promptTokenCount: 100, candidatesTokenCount: 20 } }));
    }
    if (req.url.startsWith('/graph/')) {
      if (json.type === 'text') whatsappSent.push(json);
      res.writeHead(200, { 'Content-Type': 'application/json' });
      return res.end(JSON.stringify({ messages: [{ id: `wamid.out.${RUN}.${whatsappSent.length}` }] }));
    }
    res.writeHead(404).end();
  });
});
await new Promise((r) => fake.listen(8799, '127.0.0.1', r));

async function call(path, { method = 'GET', body, auth = true, headers = {} } = {}) {
  const res = await fetch(`${base}${path}`, {
    method,
    headers: { 'Content-Type': 'application/json', ...(auth ? { Authorization: `Bearer ${key}` } : {}), ...headers },
    body: body ? (typeof body === 'string' ? body : JSON.stringify(body)) : undefined,
  });
  let json = null;
  try {
    json = await res.json();
  } catch {}
  return { status: res.status, json };
}
const chat = (path, opts = {}) => call(`/api/chat${path}`, { ...opts, auth: false });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const lastFunctionResponse = () => {
  const req = geminiRequests[geminiRequests.length - 1];
  const turn = req.contents[req.contents.length - 1];
  return turn.parts.find((p) => p.functionResponse)?.functionResponse?.response;
};

assert(key.length >= 24, 'POS_API_KEY is configured');

// ---------- Settings and knowledge pushed by the POS ----------
const pushed = await call('/api/integration/assistant/settings', {
  method: 'POST',
  body: {
    settings: {
      enabled: true, widget_enabled: true, api_key: 'test-gemini-key-0123456789', model: 'gemini-flash-lite-latest', name: 'Lina',
      greeting: 'Bonjour, je suis Lina.', allow_orders: true, show_prices: true,
      company: JSON.stringify({ name: 'H Dental Products', city: 'Oran', phone: '+213 555 00 00 00' }),
      wa_enabled: true, wa_phone_number_id: '1234567890', wa_access_token: 'wa-token-for-tests', wa_app_secret: APP_SECRET,
      wa_verify_token: VERIFY_TOKEN, wa_display_phone: '+213 555 11 22 33',
    },
  },
});
assert(pushed.status === 200 && pushed.json.saved > 5, 'POS pushes the assistant settings');
const read = await call('/api/integration/assistant/settings');
assert(read.json.settings.has_api_key === true && read.json.settings.api_key === undefined && read.json.settings.has_wa_app_secret === true, 'secrets are stored but never returned');
assert(/\/api\/whatsapp\/webhook$/.test(read.json.whatsapp_webhook_url), 'the WhatsApp webhook address of the shop is given to the POS');
assert((await call('/api/integration/assistant/settings', { auth: false })).status === 401, 'management API refuses calls without the POS key');

const kb = await call('/api/integration/assistant/knowledge', {
  method: 'POST',
  body: { articles: [
    { pos_id: 9001, title: 'Livraison', content: 'Nous livrons dans les 58 wilayas en 24 à 72 heures après confirmation.', category: 'Livraison', tags: 'livraison délai', is_active: true },
    { pos_id: 9002, title: 'Paiement', content: 'Paiement à la livraison ou par virement CCP.', category: 'Paiement', tags: 'paiement ccp', is_active: true },
  ] },
});
assert(kb.status === 200 && kb.json.articles === 2, 'POS pushes the knowledge base');

// ---------- Widget ----------
const config = await chat('/config');
assert(config.status === 200 && config.json.name === 'Lina' && config.json.whatsapp === '213555112233', 'widget config comes from the POS settings');
assert(JSON.stringify(config.json).indexOf('test-gemini-key') === -1, 'widget config never exposes the Gemini key');
assert(config.json.color === '#1b266e' && config.json.accent === '#0f96c7', 'the widget uses the shop theme (navy → cyan)');
assert((await chat('/config', { headers: { Origin: 'https://evil.example' } })).status === 403, 'another website cannot use the chat');

const session = await chat('/session', { method: 'POST', body: { page_url: `${base}/produits`, language: 'fr' } });
assert(session.status === 200 && session.json.token.length >= 32, 'a visitor opens a conversation');
const token = session.json.token;

const products = (await call('/api/integration/products')).json;
const sample = products.find((p) => p.active && p.stock >= 5) || products[0];

script.push([{ functionCall: { name: 'search_products', args: { query: sample.name.split(' ')[0] } } }], [{ text: `Nous avons ${sample.name}.` }]);
const first = await chat('/message', { method: 'POST', body: { token, message: `Bonjour, vous avez ${sample.name.split(' ')[0]} ?`, language: 'fr' } });
assert(first.status === 200 && first.json.reply.content === `Nous avons ${sample.name}.`, 'the assistant answers through Gemini (function calling)');
const searched = lastFunctionResponse();
assert(searched && searched.count > 0 && searched.products[0]._card === undefined, 'the catalogue tool searches the shop products (internal card data hidden from the model)');
assert(first.json.reply.products.length > 0 && first.json.reply.products[0].url.includes('/produit/'), 'product cards link to the shop product pages');
const system = geminiRequests[0].systemInstruction.parts[0].text;
assert(system.includes('Tu es Lina') && system.includes('Oran') && system.includes('update_order_request'), 'the system prompt uses the POS persona, company and order rules');

// Language of the answer: darija is answered in Arabic letters (Latin letters included), arabizi only when the
// customer keeps writing in it (3 messages in a row, 15 words in all); French and Arabic letters restart the count.
const newChat = async () => (await chat('/session', { method: 'POST', body: { page_url: `${base}/`, language: 'fr' } })).json.token;
let lang = await newChat();
const promptFor = async (message) => {
  script.push([{ text: 'ok' }]);
  await chat('/message', { method: 'POST', body: { token: lang, message, language: 'fr' } });
  return geminiRequests[geminiRequests.length - 1].systemInstruction.parts[0].text;
};
const answerLanguage = (prompt) => prompt.slice(prompt.lastIndexOf('Langue de cette réponse'));
const inArabicLetters = (prompt) => answerLanguage(prompt).includes('darija ALGÉRIENNE, en lettres arabes') && !answerLanguage(prompt).includes('réponds en arabizi');
const inArabizi = (prompt) => answerLanguage(prompt).includes('réponds en arabizi ALGÉRIEN');
const greeting = await promptFor('ahla');
assert(inArabicLetters(greeting), 'a greeting in Latin letters ("ahla") gets Algerian darija in Arabic letters');
assert(greeting.lastIndexOf('Langue de cette réponse') > greeting.indexOf('Date du jour'), 'the language of the answer is the last instruction of the prompt');
assert(greeting.includes('Jamais de tunisien') && greeting.includes('تلوّج'), 'the prompt forbids Tunisian, Moroccan and Egyptian words');
assert(inArabicLetters(await promptFor('salam khoya, nhws 3la gants nitrile ta3 cabinet, 3andkom ?')), 'a long first message in arabizi is still answered in Arabic letters');
assert(inArabicLetters(await promptFor('ch7al la boite ?')), 'a second arabizi message is still answered in Arabic letters');
assert(inArabizi(await promptFor('mlih, w kayen masques ta3 chirurgie ? n7eb 3 boites')), 'a customer who keeps writing in arabizi (3 messages, 15+ words) gets arabizi');
assert(answerLanguage(await promptFor('واش كاين القفازات؟ شحال العلبة؟')).includes('darija algérienne (lettres arabes)'), 'darija in Arabic letters gets an answer in darija');
assert(inArabicLetters(await promptFor('ch7al la boite ?')), 'after a message in Arabic letters, arabizi starts again from zero');
const msa = await promptFor('هل لديكم قفازات طبية؟');
assert(answerLanguage(msa).includes('toute ta réponse doit être en arabe') && !answerLanguage(msa).includes('darija'), 'standard Arabic gets an answer in Arabic');
const french = answerLanguage(await promptFor('Bonjour, avez-vous des gants ?'));
assert(french.includes('français si le message est en français') && french.includes("N'écris pas en arabizi") && !french.includes('réponds en arabizi'), 'French stays French, never arabizi');
lang = await newChat();
await promptFor('ch7al ?');
await promptFor('w ta3 ?');
assert(inArabicLetters(await promptFor('3andkom ?')), 'three very short arabizi messages are still answered in Arabic letters');

// The order details must come from the customer: an invented phone number is refused
script.push(
  [{ functionCall: { name: 'create_order_request', args: { customer_name: 'Dr Test Assistant', phone: '0555 55 55 55', wilaya: 'Oran', address: '12 rue des Tests', items: [{ reference: sample.sku, quantity: 2 }] } } }],
  [{ text: 'Quel est votre numéro de téléphone ?' }],
);
await chat('/message', { method: 'POST', body: { token, message: 'Je suis Dr Test Assistant, livrez au 12 rue des Tests à Oran, je confirme', language: 'fr' } });
const invented = lastFunctionResponse();
assert(invented.created === false && /téléphone|numéro/.test(invented.error), 'an order with a phone number the customer never wrote is refused');
const system4 = geminiRequests[geminiRequests.length - 1].systemInstruction.parts[0].text;
assert(system4.includes("N'invente JAMAIS une information sur le client") && system4.includes('created=true'), 'the prompt forbids invented customer details and early confirmations');

script.push(
  [{ functionCall: { name: 'create_order_request', args: { customer_name: 'Dr Test Assistant', phone: '0555555555', wilaya: 'Oran', address: '12 rue des Tests', items: [{ reference: sample.sku, quantity: 2 }] } } }],
  [{ text: 'Ce numéro ne semble pas valide.' }],
);
await chat('/message', { method: 'POST', body: { token, message: 'Mon numéro est 0555555555', language: 'fr' } });
assert(lastFunctionResponse().created === false && /valide/.test(lastFunctionResponse().error), 'a fake number like 0555555555 is refused');

// Order taken by the assistant = a real shop order
script.push(
  [{ functionCall: { name: 'create_order_request', args: { customer_name: 'Dr Test Assistant', phone: '0550 12 34 56', wilaya: 'Oran', address: '12 rue des Tests', items: [{ reference: sample.sku, quantity: 2 }] } } }],
  [{ text: 'Votre commande est enregistrée.' }],
);
const ordered = await chat('/message', { method: 'POST', body: { token, message: 'Pardon, mon numéro : 0550.12.34.56. Je confirme la commande', language: 'fr' } });
const created = lastFunctionResponse();
assert(ordered.status === 200 && created.created === true && /^HD-/.test(created.number), `the assistant creates a real shop order (${created.number})`);
const feed = await call(`/api/integration/orders?updated_since=${encodeURIComponent(new Date(Date.now() - 120_000).toISOString().slice(0, 19).replace('T', ' '))}&limit=100`);
const order = feed.json.data.find((o) => o.number === created.number);
assert(order && order.source === 'assistant' && order.conversationToken === token, 'the order reaches the POS feed with its source and conversation');
assert(order.items[0].sku === sample.sku && order.items[0].quantity === 2, 'the order carries the product and quantity');

script.push(
  [{ functionCall: { name: 'create_order_request', args: { customer_name: 'Dr Test Assistant', phone: '0550123456', wilaya: 'Oran', address: '12 rue des Tests', items: [{ reference: sample.sku, quantity: 2 }] } } }],
  [{ text: 'Je mets à jour votre commande.' }],
);
await chat('/message', { method: 'POST', body: { token, message: 'Ajoutez mon adresse complète', language: 'fr' } });
assert(lastFunctionResponse().created === false && lastFunctionResponse().existing_number === created.number, 'a second order in the same conversation is refused (no duplicate)');

script.push(
  [{ functionCall: { name: 'update_order_request', args: { address: '45 boulevard de la Soummam, Bir El Djir', items: [{ reference: sample.sku, quantity: 3 }] } } }],
  [{ text: 'Commande mise à jour.' }],
);
await chat('/message', { method: 'POST', body: { token, message: 'Adresse : 45 boulevard de la Soummam, et 3 unités', language: 'fr' } });
const updated = lastFunctionResponse();
assert(updated.updated === true && updated.changes.includes('adresse') && updated.changes.includes('produits'), 'the assistant completes the existing order');
const after = (await call(`/api/integration/orders?updated_since=${encodeURIComponent(new Date(Date.now() - 120_000).toISOString().slice(0, 19).replace('T', ' '))}&limit=100`)).json.data.find((o) => o.number === created.number);
assert(after.shipping.address.startsWith('45 boulevard') && after.items[0].quantity === 3, 'address and quantities are updated on the order');

// Handoff, then the team replies from the POS
script.push([{ functionCall: { name: 'handoff_to_human', args: { reason: 'Demande de remise' } } }], [{ text: 'Je transmets à un conseiller.' }]);
await chat('/message', { method: 'POST', body: { token, message: 'Je veux une remise', language: 'fr' } });
const silent = await chat('/message', { method: 'POST', body: { token, message: 'Vous êtes là ?', language: 'fr' } });
assert(silent.status === 200 && silent.json.reply === null && silent.json.status === 'human', 'after a handoff the bot stays silent');

const agent = await call(`/api/integration/assistant/conversations/${token}/reply`, { method: 'POST', body: { message: 'Bonjour, je suis Amel, je regarde votre remise.', author: 'Amel' } });
assert(agent.status === 200 && agent.json.message.role === 'agent', 'the team replies from the POS');
const polled = await chat(`/messages?token=${token}&after=${silent.json.last_id}`);
assert(polled.json.data.some((m) => m.role === 'agent' && m.content.startsWith('Bonjour, je suis Amel')), 'the visitor sees the team reply in the widget');

const back = await call(`/api/integration/assistant/conversations/${token}/status`, { method: 'POST', body: { status: 'bot' } });
assert(back.status === 200 && back.json.status === 'bot' && back.json.needs_attention === 0, 'the POS hands the conversation back to the assistant');

// Inbox feed for the POS
const inbox = await call('/api/integration/assistant/feed');
const conv = inbox.json.conversations.find((c) => c.token === token);
assert(conv && conv.channel === 'web' && conv.contact_name === 'Dr Test Assistant', 'the POS inbox feed lists the conversation with the customer name');
const types = new Set(inbox.json.demands.filter((d) => d.token === token).map((d) => d.type));
assert(['product_search', 'order_request', 'handoff'].every((t) => types.has(t)), 'demands (searches, orders, handoffs) are sent for the analytics');
const roles = new Set(inbox.json.messages.filter((m) => m.token === token).map((m) => m.role));
assert(roles.has('user') && roles.has('assistant') && roles.has('agent'), 'all messages of the conversation are in the feed');
const next = await call(`/api/integration/assistant/feed?since=${encodeURIComponent(inbox.json.cursor.since)}&after_message=${inbox.json.cursor.after_message}&after_demand=${inbox.json.cursor.after_demand}`);
assert(next.json.messages.length === 0 && next.json.demands.length === 0, 'the feed cursor only returns what is new');

// Knowledge in offline mode (no Gemini key) and disabled assistant
await call('/api/integration/assistant/settings', { method: 'POST', body: { settings: {}, clear: ['api_key'] } });
await sleep(300);
const calls = geminiRequests.length;
const offline = await chat('/message', { method: 'POST', body: { token, message: 'Quels sont les délais de livraison ?', language: 'fr' } });
assert(offline.json.reply.content.includes('58 wilayas') && geminiRequests.length === calls, 'without a Gemini key the assistant answers from the knowledge base');
const offlineDarija = await chat('/message', { method: 'POST', body: { token: lang, message: `salam, kayen ${sample.name.split(' ')[0]} ?`, language: 'fr' } });
assert(offlineDarija.json.reply.content.includes(sample.name.split(' ')[0]) && geminiRequests.length === calls, 'without Gemini, an arabizi question still finds the products');
await call('/api/integration/assistant/settings', { method: 'POST', body: { settings: { enabled: false } } });
await sleep(300);
const disabled = await chat('/message', { method: 'POST', body: { token, message: 'Bonjour', language: 'fr' } });
assert(disabled.json.reply.content.startsWith('Merci pour votre message'), 'a disabled assistant sends the absence message');
await call('/api/integration/assistant/settings', { method: 'POST', body: { settings: { enabled: true, api_key: 'test-gemini-key-0123456789' } } });
await sleep(300);

// Playground (POS settings page) uses the hosted assistant, outside the inbox
script.push([{ text: 'Réponse de test.' }]);
const play = await call('/api/integration/assistant/playground', { method: 'POST', body: { message: 'Test depuis le POS' } });
assert(play.status === 200 && play.json.reply.content === 'Réponse de test.' && play.json.mode === 'ai', 'the POS test chat is answered by the hosted assistant');
const inbox2 = await call('/api/integration/assistant/feed');
assert(!inbox2.json.conversations.some((c) => c.token === play.json.token), 'test conversations stay out of the inbox');

// ---------- WhatsApp ----------
const verifyOk = await fetch(`${base}/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=${VERIFY_TOKEN}&hub.challenge=12345`);
assert(verifyOk.status === 200 && (await verifyOk.text()) === '12345', 'Meta webhook verification succeeds with the right token');
const verifyBad = await fetch(`${base}/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345`);
assert(verifyBad.status === 403, 'a wrong verify token is refused');

const waId = `2135${Date.now().toString().slice(-8)}`;
const payload = JSON.stringify({ entry: [{ changes: [{ value: { contacts: [{ wa_id: waId, profile: { name: 'Dr WhatsApp' } }], messages: [{ id: `wamid.in.${Date.now()}`, from: waId, type: 'text', text: { body: 'Bonjour, vous livrez à Oran ?' } }] } }] }] });
const unsigned = await fetch(`${base}/api/whatsapp/webhook`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payload });
assert(unsigned.status === 403, 'an unsigned WhatsApp payload is refused');
script.push([{ text: 'Oui, nous livrons à Oran en 24 à 72 h.' }]);
const signature = `sha256=${createHmac('sha256', APP_SECRET).update(payload).digest('hex')}`;
const signed = await fetch(`${base}/api/whatsapp/webhook`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': signature }, body: payload });
assert(signed.status === 200, 'a signed WhatsApp message is accepted immediately');
for (let i = 0; i < 30 && !whatsappSent.length; i++) await sleep(300);
assert(whatsappSent.length === 1 && whatsappSent[0].to === waId && whatsappSent[0].text.body.startsWith('Oui, nous livrons'), 'the assistant answers on WhatsApp');
await fetch(`${base}/api/whatsapp/webhook`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': signature }, body: payload });
await sleep(1500);
assert(whatsappSent.length === 1, 'a message delivered twice by Meta is answered once');
const waFeed = await call('/api/integration/assistant/feed');
const waConv = waFeed.json.conversations.find((c) => c.contact_id === waId);
assert(waConv && waConv.channel === 'whatsapp' && waConv.contact_name === 'Dr WhatsApp', 'the WhatsApp conversation is in the POS inbox feed');
const waReply = await call(`/api/integration/assistant/conversations/${waConv.token}/reply`, { method: 'POST', body: { message: 'Un conseiller vous rappelle.', author: 'Amel' } });
if (!(waReply.status === 200 && waReply.json.message?.delivery_status === 'sent' && whatsappSent.length === 2)) console.error(JSON.stringify(waReply), whatsappSent.length);
assert(waReply.status === 200 && waReply.json.message.delivery_status === 'sent' && whatsappSent.length === 2, 'a team reply from the POS is delivered on WhatsApp');

// ---------- Deleting test data from the POS ----------
const deletedConv = await call(`/api/integration/assistant/conversations/${waConv.token}`, { method: 'DELETE' });
const afterDelete = await call('/api/integration/assistant/feed');
assert(deletedConv.status === 200 && !afterDelete.json.conversations.some((c) => c.token === waConv.token), 'the POS can delete a conversation on the shop');
const stockBefore = (await call('/api/integration/products')).json.find((p) => p.sku === sample.sku).stock;
const deletedOrder = await call(`/api/integration/orders/${created.number}`, { method: 'DELETE' });
const stockAfter = (await call('/api/integration/products')).json.find((p) => p.sku === sample.sku).stock;
assert(deletedOrder.status === 200 && deletedOrder.json.restocked === true && stockAfter === stockBefore + 3, 'deleting a test order removes it and puts its stock back');
assert((await call(`/api/integration/orders/${created.number}`, { method: 'DELETE' })).status === 404, 'a deleted order is gone');

// ---------- Clean up ----------
await call('/api/integration/assistant/settings', { method: 'POST', body: { settings: { enabled: false, wa_enabled: false }, clear: ['api_key', 'wa_access_token', 'wa_app_secret'] } });
fake.close();
console.log(`\nAll ${passed} assistant checks passed.`);
