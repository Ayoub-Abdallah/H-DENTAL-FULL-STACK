import { ConflictException, Injectable } from '@nestjs/common';
import { DbService } from '../../common/db.service.js';
import { mediaUrl } from '../../common/mappers.js';
import { PosWebhookService } from '../../common/pos-webhook.service.js';
import { OrdersService } from '../orders/orders.service.js';
import { checkoutSchema } from '../orders/orders.schemas.js';
import type { AssistantConfig } from './assistant.settings.js';

export type Conversation = {
  id: number;
  token: string;
  channel: 'web' | 'whatsapp' | 'test';
  contact_id: string | null;
  contact_name: string | null;
  contact_phone: string | null;
  status: 'bot' | 'human' | 'closed';
  needs_attention: number;
  language: string | null;
  meta: string;
};

export type ProductCard = {
  id: number;
  reference: string;
  name: string;
  brand: string | null;
  price: number | null;
  unit: string | null;
  availability: string;
  status: string;
  image: string | null;
  url: string;
};

type Demand = { type: string; query: string | null; productSku: string | null; results: number };

/** State of one assistant turn: the tools record what they surfaced and what customers asked for. */
export class TurnContext {
  surfaced: ProductCard[] = [];
  demands: Demand[] = [];
  conversationChanges: Record<string, unknown> = {};
  usedArticles = new Set<number>();
  /** Earlier customer messages (oldest first), to follow the customer's writing habits. */
  previousCustomerMessages: string[] = [];
  /** The message being answered. */
  currentMessage = '';
  constructor(
    public conversation: Conversation,
    public config: AssistantConfig,
    public baseUrl: string,
  ) {}
}

const STOP_WORDS = new Set([
  'de', 'du', 'des', 'le', 'la', 'les', 'un', 'une', 'pour', 'avec', 'et', 'en', 'je', 'j', 'veux', 'voudrais', 'cherche',
  'besoin', 'avez', 'vous', 'il', 'y', 'a', 'est', 'ce', 'que', 'qui', 'quoi', 'on', 'au', 'aux', 'mon', 'ma', 'mes',
  'bonjour', 'bonsoir', 'salut', 'svp', 'stp', 'merci', 'please', 'hello', 'hey', 'hi', 'coucou', 'salam', 'slt', 'bjr', 'cc',
  'ok', 'oui', 'non', 'do', 'you', 'have', 'the', 'is', 'any', 'ca', 'va', 'comment',
  'auriez', 'disponible', 'dispo', 'possible', 'prix', 'combien', 'quel', 'quelle', 'quels', 'quelles',
  // Darija in Latin letters (arabizi) and in Arabic letters: greetings, questions and fillers, not products.
  'wach', 'wesh', 'wch', 'kayen', 'kayn', 'kain', 'kayna', 'chhal', 'ch7al', 'sh7al', 'chehal', '3andkom', '3endkom', 'andkom', 'nheb', 'nhab',
  'nhob', 'bghit', 'bzaf', 'bezaf', 'rani', 'rak', 'raki', 'dyal', 'ta3', 'kifach', 'win', 'khoya', 'khouya', 'saha', 'sahit', 'ya3tik',
  'makach', 'mazal', 'labas', 'lbas', 'inchallah', 'wallah', 'zeama', 'za3ma', 'chwiya', 'chouia', 'hadi', 'hada', 'mlih', 'ana', 'nta', 'nti',
  'ndir', 'nchri', 'nechri', 'b9adeh', 'ghali', 'rkhis', 'ya', 'ih', 'eh', 'khti', 'sahbi', 'salamou', 'alaykoum', 'alikoum', 'slm',
  'ahla', 'ahlan', 'marhba', 'cv', 'hamdoulah', 't7ews', 'n7ews', '9edach', 'qedach', 'قداش', 'تحوس', 'مرحبا', 'أهلا', 'اهلا',
  'واش', 'كاين', 'كاينة', 'شحال', 'عندكم', 'نحب', 'بغيت', 'السلام', 'عليكم', 'سلام', 'مرحبا', 'خويا', 'ممكن', 'من', 'فضلك', 'تاع', 'ديال',
  'هل', 'لديكم', 'يوجد', 'كم', 'سعر', 'ثمن', 'بزاف', 'صحا', 'يعطيك',
]);

const ARABIC_DIGITS = /[٠-٩۰-۹]/g;

/** Arabic-Indic digits (٠١٢…) as ASCII digits. */
function asciiDigits(text: string): string {
  return text.replace(ARABIC_DIGITS, (d) => String((d.charCodeAt(0) - (d >= '۰' ? 0x06f0 : 0x0660)) % 10));
}

/** A phone number in local Algerian form (0XXXXXXXXX), whatever way it was written (+213, spaces, dots…). */
export function localPhone(text: string): string {
  const digits = asciiDigits(String(text ?? '')).replace(/\D/g, '');
  if (digits.startsWith('00213')) return `0${digits.slice(5)}`;
  if (digits.startsWith('213') && digits.length >= 11) return `0${digits.slice(3)}`;
  return digits;
}

/** A real-looking Algerian number: mobile 05/06/07 + 8 digits or landline, not 0555555555 or 0123456789. */
export function isPlausiblePhone(local: string): boolean {
  if (!/^0[5-7]\d{8}$/.test(local) && !/^0[1-4]\d{7,8}$/.test(local)) return false;
  const rest = local.slice(2);
  if (/^(\d)\1+$/.test(rest)) return false;
  if ('0123456789012'.includes(local.slice(1)) || '9876543210987'.includes(local.slice(1))) return false;
  return true;
}

/** Phone numbers the customer wrote in the conversation (local form). */
export function phonesWritten(messages: string[]): Set<string> {
  const found = new Set<string>();
  for (const message of messages) {
    for (const match of asciiDigits(message).matchAll(/(?:\+|00)?\d[\d\s.\-()/]{6,22}\d/g)) {
      const local = localPhone(match[0]);
      if (local.length >= 9) found.add(local);
    }
  }
  return found;
}

/** True when one word (3+ letters) of the value appears in what the customer wrote. */
export function writtenByCustomer(value: string, messages: string[]): boolean {
  const words = fold(value).split(/[^\p{L}\p{N}]+/u).filter((w) => w.length >= 3 && !['docteur', 'cabinet', 'clinique', 'rue', 'cite', 'wilaya'].includes(w));
  if (!words.length) return true;
  const written = fold(messages.join(' '));
  return words.some((w) => written.includes(w));
}

/** Lower case without accents ("Anesthésie" → "anesthesie"). */
export function fold(text: string): string {
  return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

const TRIM = /^[\s.,;:!?()"'«»-]+|[\s.,;:!?()"'«»-]+$/g;

/** Search terms of a sentence, without stop words (max 6). */
export function terms(text: string): string[] {
  const out: string[] = [];
  for (const raw of fold(text).split(/[\s'’]+/u)) {
    const term = raw.replace(TRIM, '');
    if ([...term].length >= 2 && !STOP_WORDS.has(term) && !out.includes(term)) out.push(term);
    if (out.length >= 6) break;
  }
  return out;
}

/** Search words of a customer sentence, original spelling kept ("Bonjour, vous avez des gants nitrile ?" → "gants nitrile"). */
export function keywords(text: string): string {
  const kept = new Set(terms(text));
  const seen = new Set<string>();
  const words: string[] = [];
  for (const raw of text.split(/[\s'’]+/u)) {
    const word = raw.replace(TRIM, '');
    const key = fold(word);
    if (kept.has(key) && !seen.has(key)) {
      seen.add(key);
      words.push(word);
    }
  }
  return words.join(' ');
}

export function formatDa(value: number): string {
  return `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(value).replace(/ | /g, ' ')} DA`;
}

const ORDER_ITEMS = {
  type: 'ARRAY',
  description: 'Produits commandés.',
  items: {
    type: 'OBJECT',
    properties: {
      reference: { type: 'STRING', description: 'Référence du produit.' },
      quantity: { type: 'NUMBER', description: 'Quantité.' },
    },
    required: ['reference', 'quantity'],
  },
};

/**
 * Functions the assistant can call. Every answer about price or stock comes from the shop
 * catalogue (never from the model's memory) and every call is recorded for the demand analytics.
 */
@Injectable()
export class AssistantToolsService {
  constructor(
    private readonly db: DbService,
    private readonly orders: OrdersService,
    private readonly posWebhook: PosWebhookService,
  ) {}

  declarations(config: AssistantConfig): Record<string, any>[] {
    const tools: Record<string, any>[] = [
      {
        name: 'search_products',
        description:
          'Recherche des produits dentaires du catalogue H Dental par nom, usage, marque, catégorie ou référence. À utiliser avant toute réponse sur un produit, un prix ou une disponibilité.',
        parameters: {
          type: 'OBJECT',
          properties: {
            query: { type: 'STRING', description: 'Mots-clés en français (ex. "composite A2", "gants nitrile", "anesthésie articaïne").' },
            category: { type: 'STRING', description: 'Catégorie facultative (ex. Endodontie, Anesthésie, Consommables).' },
            max_price: { type: 'NUMBER', description: 'Prix maximum en DA, facultatif.' },
          },
          required: ['query'],
        },
      },
      {
        name: 'get_product_details',
        description: "Détails complets d'un produit (description, marque, unité, prix, disponibilité) à partir de sa référence.",
        parameters: {
          type: 'OBJECT',
          properties: { reference: { type: 'STRING', description: 'Référence du produit (ex. HD-0105).' } },
          required: ['reference'],
        },
      },
      {
        name: 'search_knowledge',
        description:
          "Cherche dans la base de connaissances H Dental : livraison, paiement, retours, garanties, horaires, conseils d'utilisation, informations société.",
        parameters: { type: 'OBJECT', properties: { query: { type: 'STRING', description: 'La question ou ses mots-clés.' } }, required: ['query'] },
      },
      {
        name: 'handoff_to_human',
        description:
          'Transfère la conversation à un conseiller humain : réclamation, demande de devis complexe, question sans réponse fiable, ou si le client le demande.',
        parameters: {
          type: 'OBJECT',
          properties: { reason: { type: 'STRING', description: 'Résumé court de la demande pour le conseiller.' } },
          required: ['reason'],
        },
      },
      {
        name: 'report_unanswered',
        description: 'Signale une question à laquelle tu ne peux pas répondre avec les outils, pour enrichir la base de connaissances.',
        parameters: {
          type: 'OBJECT',
          properties: { question: { type: 'STRING', description: 'La question du client, reformulée.' } },
          required: ['question'],
        },
      },
    ];

    if (config.allow_orders) {
      tools.push(
        {
          name: 'create_order_request',
          description:
            "Enregistre la commande du client, UNIQUEMENT après qu'il a confirmé le récapitulatif (produits, quantités, nom, téléphone, wilaya, adresse).",
          parameters: {
            type: 'OBJECT',
            properties: {
              customer_name: { type: 'STRING', description: 'Nom du client ou du cabinet.' },
              phone: { type: 'STRING', description: 'Téléphone du client.' },
              wilaya: { type: 'STRING', description: 'Wilaya de livraison.' },
              address: { type: 'STRING', description: 'Adresse de livraison.' },
              notes: { type: 'STRING', description: 'Précisions éventuelles.' },
              new_order: {
                type: 'BOOLEAN',
                description: "true seulement si le client veut une commande SÉPARÉE alors qu'une commande est déjà en attente dans la conversation.",
              },
              items: ORDER_ITEMS,
            },
            required: ['customer_name', 'phone', 'wilaya', 'address', 'items'],
          },
        },
        {
          name: 'update_order_request',
          description:
            "Complète ou corrige une commande déjà enregistrée dans cette conversation (adresse, téléphone, nom, wilaya, notes, ou liste complète des produits). À utiliser au lieu de créer un doublon.",
          parameters: {
            type: 'OBJECT',
            properties: {
              number: { type: 'STRING', description: 'Numéro de la commande (HD-…). Par défaut la dernière commande en attente de la conversation.' },
              customer_name: { type: 'STRING', description: 'Nom du client ou du cabinet.' },
              phone: { type: 'STRING', description: 'Téléphone.' },
              wilaya: { type: 'STRING', description: 'Wilaya de livraison.' },
              address: { type: 'STRING', description: 'Adresse de livraison complète.' },
              notes: { type: 'STRING', description: 'Précisions éventuelles.' },
              items: { ...ORDER_ITEMS, description: "Nouvelle liste COMPLÈTE des produits (remplace l'ancienne)." },
            },
          },
        },
      );
    }
    return tools;
  }

  async call(ctx: TurnContext, name: string, args: Record<string, any>): Promise<Record<string, any>> {
    switch (name) {
      case 'search_products':
        return this.searchProducts(ctx, String(args.query ?? ''), args.category ? String(args.category) : null, args.max_price != null ? Number(args.max_price) : null);
      case 'get_product_details':
        return this.productDetails(ctx, String(args.reference ?? ''));
      case 'search_knowledge':
        return this.searchKnowledge(ctx, String(args.query ?? ''));
      case 'create_order_request':
        return this.createOrderRequest(ctx, args);
      case 'update_order_request':
        return this.updateOrderRequest(ctx, args);
      case 'handoff_to_human':
        return this.handoff(ctx, String(args.reason ?? ''));
      case 'report_unanswered':
        return this.reportUnanswered(ctx, String(args.question ?? ''));
      default:
        return { error: 'Outil inconnu.' };
    }
  }

  // ---------- Catalogue ----------

  async findProducts(query: string, category: string | null = null, maxPrice: number | null = null, limit = 8) {
    const words = terms(query);
    const raw = query.trim();
    if (!words.length && !raw) return [];

    const like: string[] = [];
    const params: (string | number)[] = [raw];
    for (const term of new Set([...words, ...raw.toLowerCase().split(/\s+/).filter((w) => w.length >= 2)].slice(0, 10))) {
      like.push(`p.name_fr LIKE ? OR p.name_en LIKE ? OR p.name_ar LIKE ? OR p.sku LIKE ? OR p.short_fr LIKE ? OR b.name LIKE ? OR c.name_fr LIKE ?`);
      params.push(...Array(7).fill(`%${term}%`));
    }
    const rows = await this.db.all<Record<string, any>>(
      `SELECT p.id, p.slug, p.sku, p.name_fr, p.name_ar, p.name_en, p.short_fr, p.description_fr, p.price, p.stock, p.unit, p.image_key,
              c.name_fr AS category_name, b.name AS brand_name
         FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN brands b ON b.id = p.brand_id
        WHERE p.is_active = 1 AND (p.sku = ? COLLATE NOCASE ${like.length ? 'OR ' + like.join(' OR ') : ''})
        LIMIT 80`,
      params,
    );

    const wantedCategory = category ? fold(category) : null;
    return rows
      .filter((p) => maxPrice == null || p.price <= maxPrice)
      .filter((p) => !wantedCategory || fold(String(p.category_name ?? '')).includes(wantedCategory))
      .map((p) => {
        const name = fold(`${p.name_fr} ${p.name_en}`);
        const haystack = fold(`${p.name_fr} ${p.name_en} ${p.brand_name ?? ''} ${p.category_name ?? ''} ${p.sku} ${p.short_fr ?? ''}`);
        let score = words.reduce((sum, term) => sum + (haystack.includes(term) ? (name.includes(term) ? 3 : 1) : 0), 0);
        if (String(p.sku).toLowerCase() === raw.toLowerCase()) score += 10;
        if (p.name_ar && raw && String(p.name_ar).includes(raw)) score += 3;
        return { p, score };
      })
      .filter((x) => x.score > 0)
      .sort((a, b) => b.score - a.score)
      .slice(0, limit)
      .map((x) => x.p);
  }

  describe(ctx: TurnContext, p: Record<string, any>, details = false): Record<string, any> {
    const stock = Number(p.stock ?? 0);
    const status = stock <= 0 ? 'out' : stock <= 5 ? 'low' : 'ok';
    const availability = status === 'out' ? 'Rupture de stock' : status === 'low' ? 'Stock limité' : 'En stock';
    const row: Record<string, any> = {
      reference: p.sku,
      name: p.name_fr,
      brand: p.brand_name ?? null,
      category: p.category_name ?? null,
      unit: p.unit ?? null,
      availability,
    };
    if (ctx.config.show_prices) row.price_da = p.price;
    if (ctx.config.show_stock) row.quantity_available = Math.max(0, stock);
    if (details) {
      row.summary = p.short_fr ?? null;
      row.description = String(p.description_fr ?? '').replace(/<[^>]+>/g, '').slice(0, 600);
    }
    const image = mediaUrl(p.image_key);
    row._card = {
      id: p.id,
      reference: p.sku,
      name: p.name_fr,
      brand: p.brand_name ?? null,
      price: ctx.config.show_prices ? p.price : null,
      unit: p.unit ?? null,
      availability,
      status,
      image: image ? `${ctx.baseUrl}${image}` : null,
      url: `${ctx.baseUrl}/produit/${p.slug}`,
    } satisfies ProductCard;
    return row;
  }

  async searchProducts(ctx: TurnContext, query: string, category: string | null = null, maxPrice: number | null = null) {
    const products = await this.findProducts(query, category, maxPrice);
    const rows = products.map((p) => this.describe(ctx, p));
    this.surface(ctx, rows.slice(0, 4));
    ctx.demands.push({ type: 'product_search', query, productSku: products[0]?.sku ?? null, results: rows.length });
    return {
      count: rows.length,
      products: rows,
      note: rows.length ? null : 'Aucun produit trouvé : propose une alternative proche, ou un transfert vers un conseiller.',
    };
  }

  async productDetails(ctx: TurnContext, reference: string) {
    const p = await this.db.first<Record<string, any>>(
      `SELECT p.*, c.name_fr AS category_name, b.name AS brand_name
         FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN brands b ON b.id = p.brand_id
        WHERE p.is_active = 1 AND (p.sku = ? COLLATE NOCASE OR p.slug = ?) LIMIT 1`,
      [reference.trim(), reference.trim()],
    );
    if (!p) return { found: false, note: 'Référence inconnue : utilise search_products.' };
    const row = this.describe(ctx, p, true);
    this.surface(ctx, [row]);
    ctx.demands.push({ type: 'product_view', query: p.name_fr, productSku: p.sku, results: 1 });
    return { found: true, product: row };
  }

  // ---------- Knowledge base ----------

  async findArticles(query: string, limit = 3) {
    const words = [...new Set([...fold(query).split(/\s+/), ...query.toLowerCase().split(/\s+/)])]
      .map((w) => w.replace(TRIM, ''))
      .filter((w) => [...w].length >= 4)
      .slice(0, 8);
    if (!words.length) return [];
    const conditions = words.map(() => 'title LIKE ? OR tags LIKE ? OR content LIKE ?').join(' OR ');
    const rows = await this.db.all<{ id: number; title: string; content: string; tags: string | null }>(
      `SELECT id, title, content, tags FROM kb_articles WHERE is_active = 1 AND (${conditions}) LIMIT 30`,
      words.flatMap((w) => [`%${w}%`, `%${w}%`, `%${w}%`]),
    );
    return rows
      .map((a) => {
        const title = fold(`${a.title} ${a.tags ?? ''}`);
        const body = fold(a.content);
        const score = words.reduce((s, w) => s + (title.includes(fold(w)) ? 3 : 0) + (body.includes(fold(w)) ? 1 : 0), 0);
        return { a, score };
      })
      .sort((x, y) => y.score - x.score)
      .slice(0, limit)
      .map((x) => x.a);
  }

  async searchKnowledge(ctx: TurnContext, query: string) {
    const articles = await this.findArticles(query);
    articles.forEach((a) => ctx.usedArticles.add(a.id));
    ctx.demands.push({ type: 'knowledge_search', query, productSku: null, results: articles.length });
    return { count: articles.length, articles: articles.map((a) => ({ title: a.title, content: a.content.slice(0, 1500) })) };
  }

  // ---------- Orders (real shop orders, linked to the conversation) ----------

  private async openOrder(ctx: TurnContext) {
    return this.db.first<{ id: number; number: string; status: string }>(
      `SELECT id, number, status FROM orders WHERE conversation_id = ? AND status = 'pending' AND source IN ('assistant', 'whatsapp') ORDER BY id DESC LIMIT 1`,
      [ctx.conversation.id],
    );
  }

  private async resolveItems(items: unknown[]) {
    const wanted = (Array.isArray(items) ? items : [])
      .map((i: any) => ({ reference: String(i?.reference ?? '').trim(), quantity: Math.round(Number(i?.quantity ?? 0)) }))
      .filter((i) => i.reference);
    if (!wanted.length) return { lines: [] as { productId: number; sku: string; quantity: number }[], missing: [] as string[] };
    const refs = wanted.map((i) => i.reference);
    const marks = refs.map(() => '?').join(',');
    const products = await this.db.all<{ id: number; sku: string; slug: string }>(
      `SELECT id, sku, slug FROM products WHERE is_active = 1 AND (sku COLLATE NOCASE IN (${marks}) OR slug IN (${marks}))`,
      [...refs, ...refs],
    );
    const lines: { productId: number; sku: string; quantity: number }[] = [];
    const missing: string[] = [];
    for (const item of wanted) {
      const product = products.find((p) => p.sku.toLowerCase() === item.reference.toLowerCase() || p.slug === item.reference);
      if (!product || item.quantity < 1) missing.push(item.reference);
      else lines.push({ productId: product.id, sku: product.sku, quantity: Math.min(item.quantity, 999) });
    }
    return { lines, missing };
  }

  async createOrderRequest(ctx: TurnContext, args: Record<string, any>) {
    if (ctx.conversation.channel === 'test') {
      return { created: false, note: 'Conversation de test : aucune commande réelle n\'est enregistrée. Indique que la commande serait créée à ce stade.' };
    }
    const open = await this.openOrder(ctx);
    if (open && !args.new_order) {
      return {
        created: false,
        existing_number: open.number,
        note: "Une commande en attente existe déjà dans cette conversation : utilise update_order_request pour la compléter ou la corriger. Ne crée une nouvelle commande (new_order=true) que si le client veut explicitement une commande séparée.",
      };
    }
    const { lines, missing } = await this.resolveItems(args.items as unknown[]);
    if (!lines.length) return { created: false, error: 'Aucun produit valide. Vérifie les références avec search_products.', unknown_references: missing };

    const detailsError = this.customerDetailsError(ctx, args, true);
    if (detailsError) return { created: false, error: detailsError };
    const phone = localPhone(String(args.phone ?? ''));

    const locale = ['fr', 'ar', 'en'].includes(ctx.conversation.language ?? '') ? (ctx.conversation.language as 'fr' | 'ar' | 'en') : 'fr';
    const parsed = checkoutSchema.safeParse({
      items: lines.map((l) => ({ productId: l.productId, quantity: l.quantity })),
      customer: { fullName: String(args.customer_name ?? '').trim() || 'Client', phone: phone.replace(/[^+0-9 ()-]/g, '').slice(0, 20), email: '' },
      shipping: { country: 'DZ', wilaya: String(args.wilaya ?? '').trim(), address: String(args.address ?? '').trim() },
      paymentMethod: 'cod',
      notes: String(args.notes ?? '').trim().slice(0, 900) || undefined,
      locale,
    });
    if (!parsed.success) {
      const fields = parsed.error.issues.map((i) => i.path.join('.')).join(', ');
      return { created: false, error: `Informations incomplètes ou invalides (${fields}) : redemande-les au client.` };
    }

    let order: Record<string, any>;
    try {
      order = await this.orders.create(parsed.data);
    } catch (err) {
      if (err instanceof ConflictException) {
        const issues = (err.getResponse() as any)?.fields?.issues ?? [];
        return { created: false, error: 'Stock insuffisant pour une partie de la commande : propose une quantité disponible ou une alternative.', issues };
      }
      throw err;
    }

    const source = ctx.conversation.channel === 'whatsapp' ? 'whatsapp' : 'assistant';
    await this.db.batch([
      this.db.prepare(`UPDATE orders SET source = ?, conversation_id = ? WHERE id = ?`, [source, ctx.conversation.id, order.id]),
      this.db.prepare(`UPDATE order_events SET note = ? WHERE order_id = ? AND status = 'pending' AND note IS NULL`, [
        source === 'whatsapp' ? "Commande prise par l'assistant sur WhatsApp" : "Commande prise par l'assistant du site",
        order.id,
      ]),
    ]);
    this.posWebhook.notify('order.created', { ...order, source, conversationToken: ctx.conversation.token });

    ctx.conversationChanges.needs_attention = 1;
    if (!ctx.conversation.contact_name) ctx.conversationChanges.contact_name = order.customer?.fullName ?? null;
    if (!ctx.conversation.contact_phone) ctx.conversationChanges.contact_phone = phone;
    ctx.demands.push({ type: 'order_request', query: order.number, productSku: null, results: lines.length });

    return {
      created: true,
      number: order.number,
      ...(ctx.config.show_prices ? { subtotal_da: order.subtotal, shipping_da: order.shippingFee, total_da: order.total } : { prices: 'communiqués par l\'équipe' }),
      unknown_references: missing,
      next_step: 'Annonce le numéro au client et précise qu\'un conseiller le rappelle pour confirmer la livraison.',
    };
  }

  /**
   * The order details must come from the customer, never from the model: the phone number has to be written
   * in the conversation (or known from WhatsApp), the name and the address too. Returns what to ask for.
   */
  customerDetailsError(ctx: TurnContext, args: Record<string, any>, creating: boolean): string | null {
    const written = [...ctx.previousCustomerMessages, ctx.currentMessage].filter(Boolean);
    const arabicScript = written.some((m) => /\p{Script=Arabic}/u.test(m));
    const phoneArg = String(args.phone ?? '').trim();

    if (creating || phoneArg) {
      const phone = localPhone(phoneArg);
      const known = phonesWritten(written);
      // WhatsApp gives the real number; on the site it is known only once the customer gave it for an order.
      if (ctx.conversation.contact_phone) known.add(localPhone(ctx.conversation.contact_phone));

      if (!phone) {
        return "Le client n'a pas encore donné son numéro de téléphone : demande-le-lui avant d'enregistrer la commande. N'invente jamais de numéro.";
      }
      if (!known.has(phone)) {
        return "Ce numéro n'a pas été écrit par le client dans cette conversation : demande-lui son numéro de téléphone. N'invente jamais de numéro et ne prétends pas le connaître.";
      }
      if (!isPlausiblePhone(phone)) {
        return 'Le numéro donné ne ressemble pas à un numéro algérien valide (ex. 05 55 12 34 56) : redemande-le au client.';
      }
    }

    const name = String(args.customer_name ?? '').trim();
    if (creating && !name) return "Demande au client son nom (ou celui du cabinet) avant d'enregistrer la commande.";
    if (name && !arabicScript && ctx.conversation.contact_name !== name && !writtenByCustomer(name, written)) {
      return "Ce nom n'a pas été donné par le client dans la conversation : demande-lui son nom. N'invente jamais d'information.";
    }

    const address = String(args.address ?? '').trim();
    if (creating && (!address || !String(args.wilaya ?? '').trim())) return "Demande au client sa wilaya et son adresse de livraison avant d'enregistrer la commande.";
    if (address && !arabicScript && !writtenByCustomer(address, written)) {
      return "Cette adresse n'a pas été donnée par le client : demande-lui son adresse de livraison. N'invente jamais d'information.";
    }

    return null;
  }

  async updateOrderRequest(ctx: TurnContext, args: Record<string, any>) {
    const order = args.number
      ? await this.db.first<{ id: number; number: string; status: string }>(
          `SELECT id, number, status FROM orders WHERE conversation_id = ? AND number = ?`,
          [ctx.conversation.id, String(args.number).trim().toUpperCase()],
        )
      : await this.openOrder(ctx);
    if (!order) return { updated: false, error: 'Aucune commande de cette conversation à modifier : utilise create_order_request.' };
    if (order.status !== 'pending') {
      return { updated: false, error: "Cette commande est déjà prise en charge par l'équipe : propose de transférer à un conseiller (handoff_to_human)." };
    }

    const changes: string[] = [];
    const sets: string[] = [];
    const params: (string | number | null)[] = [];
    const detailsError = this.customerDetailsError(ctx, args, false);
    if (detailsError) return { updated: false, error: detailsError };
    if (args.phone && String(args.phone).trim()) {
      sets.push('phone = ?');
      params.push(localPhone(String(args.phone)));
      changes.push('téléphone');
    }
    const fields: [string, string, number, string][] = [
      ['customer_name', 'customer_name', 120, 'nom'],
      ['wilaya', 'wilaya', 80, 'wilaya'],
      ['address', 'address', 300, 'adresse'],
      ['notes', 'notes', 1000, 'notes'],
    ];
    for (const [arg, column, max, label] of fields) {
      const value = String(args[arg] ?? '').trim();
      if (value) {
        sets.push(`${column} = ?`);
        params.push(value.slice(0, max));
        changes.push(label);
      }
    }

    const statements: D1PreparedStatement[] = [];
    let missing: string[] = [];
    if (Array.isArray(args.items) && args.items.length) {
      const resolved = await this.resolveItems(args.items);
      missing = resolved.missing;
      if (!resolved.lines.length) return { updated: false, error: 'Aucun produit valide. Vérifie les références avec search_products.', unknown_references: missing };

      const current = await this.db.all<{ product_id: number; quantity: number }>(`SELECT product_id, quantity FROM order_items WHERE order_id = ?`, [order.id]);
      const ids = [...new Set(resolved.lines.map((l) => l.productId))];
      const products = await this.db.all<{ id: number; sku: string; name_fr: string; name_ar: string; name_en: string; price: number; stock: number; image_key: string | null }>(
        `SELECT id, sku, name_fr, name_ar, name_en, price, stock, image_key FROM products WHERE id IN (${ids.map(() => '?').join(',')})`,
        ids,
      );
      const merged = new Map<number, number>();
      for (const l of resolved.lines) merged.set(l.productId, (merged.get(l.productId) ?? 0) + l.quantity);
      const short: string[] = [];
      for (const [id, quantity] of merged) {
        const p = products.find((x) => x.id === id)!;
        const back = current.filter((c) => c.product_id === id).reduce((s, c) => s + c.quantity, 0);
        if (p.stock + back < quantity) short.push(`${p.sku} (disponible : ${p.stock + back})`);
      }
      if (short.length) return { updated: false, error: `Stock insuffisant : ${short.join(', ')}. Propose une quantité disponible.` };

      const subtotal = [...merged].reduce((s, [id, q]) => s + products.find((x) => x.id === id)!.price * q, 0);
      const country = (await this.db.first<{ country: string }>(`SELECT country FROM orders WHERE id = ?`, [order.id]))?.country ?? 'DZ';
      const shipping = await this.orders.shippingFee(subtotal, country);
      for (const c of current) {
        if (c.product_id) statements.push(this.db.prepare(`UPDATE products SET stock = stock + ?, sales_count = MAX(0, sales_count - ?) WHERE id = ?`, [c.quantity, c.quantity, c.product_id]));
      }
      statements.push(this.db.prepare(`DELETE FROM order_items WHERE order_id = ?`, [order.id]));
      const lang = (['fr', 'ar', 'en'].includes(ctx.conversation.language ?? '') ? ctx.conversation.language : 'fr') as 'fr' | 'ar' | 'en';
      for (const [id, quantity] of merged) {
        const p = products.find((x) => x.id === id)!;
        statements.push(
          this.db.prepare(
            `INSERT INTO order_items (order_id, product_id, sku, name, image_key, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
            [order.id, id, p.sku, p[`name_${lang}`] || p.name_fr, p.image_key, p.price, quantity, p.price * quantity],
          ),
          this.db.prepare(`UPDATE products SET stock = stock - ?, sales_count = sales_count + ? WHERE id = ?`, [quantity, quantity, id]),
        );
      }
      sets.push('subtotal = ?', 'shipping_fee = ?', 'total = ?');
      params.push(subtotal, shipping, subtotal + shipping);
      changes.push('produits');
    }

    if (!changes.length) return { updated: false, error: 'Aucune modification fournie.' };

    statements.push(
      this.db.prepare(`UPDATE orders SET ${sets.join(', ')}, updated_at = datetime('now') WHERE id = ?`, [...params, order.id]),
      this.db.prepare(`INSERT INTO order_events (order_id, status, note) VALUES (?, 'pending', ?)`, [order.id, `Modifiée par l'assistant : ${changes.join(', ')}`]),
    );
    try {
      await this.db.batch(statements);
    } catch (err) {
      if (String(err).includes('CHECK constraint')) return { updated: false, error: 'Le stock vient de changer : propose de revérifier les quantités.' };
      throw err;
    }
    ctx.conversationChanges.needs_attention = 1;
    const fresh = await this.db.first<{ total: number; subtotal: number }>(`SELECT subtotal, total FROM orders WHERE id = ?`, [order.id]);
    return { updated: true, number: order.number, changes, subtotal_da: fresh?.subtotal, total_da: fresh?.total, unknown_references: missing };
  }

  // ---------- Team ----------

  handoff(ctx: TurnContext, reason: string) {
    if (ctx.conversation.channel !== 'test') {
      ctx.conversationChanges.status = 'human';
      ctx.conversationChanges.needs_attention = 1;
      ctx.conversationChanges.handoff_reason = reason.slice(0, 300);
    }
    ctx.demands.push({ type: 'handoff', query: reason.slice(0, 190), productSku: null, results: 0 });
    return { transferred: true, say: ctx.config.handoff_message };
  }

  reportUnanswered(ctx: TurnContext, question: string) {
    ctx.demands.push({ type: 'unanswered', query: question.slice(0, 190), productSku: null, results: 0 });
    return { recorded: true };
  }

  private surface(ctx: TurnContext, rows: Record<string, any>[]) {
    for (const row of rows) {
      const card = row._card as ProductCard | undefined;
      if (card && !ctx.surfaced.some((c) => c.id === card.id)) ctx.surfaced.push(card);
    }
    ctx.surfaced = ctx.surfaced.slice(0, 6);
  }

  /** Results sent back to the model: internal card data removed. */
  static forModel(value: unknown): any {
    if (Array.isArray(value)) return value.map((v) => AssistantToolsService.forModel(v));
    if (value && typeof value === 'object') {
      const out: Record<string, unknown> = {};
      for (const [k, v] of Object.entries(value)) if (k !== '_card') out[k] = AssistantToolsService.forModel(v);
      return out;
    }
    return value;
  }
}
