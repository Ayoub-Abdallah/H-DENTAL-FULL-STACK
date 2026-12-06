import { Injectable } from '@nestjs/common';
import { DbService } from '../../common/db.service.js';

/** Secrets pushed by the POS: never returned by any public endpoint. */
export const ASSISTANT_SECRETS = ['api_key', 'wa_access_token', 'wa_app_secret'] as const;

export const ASSISTANT_DEFAULTS = {
  enabled: false,
  model: 'gemini-flash-lite-latest',
  temperature: 0.4,
  max_tokens: 1024,
  history_size: 16,
  name: 'Lina',
  role: 'conseillère commerciale de H Dental Products',
  tone: 'professionnel, chaleureux et concis',
  greeting:
    "Bonjour 👋 Je suis Lina, l'assistante de H Dental Products. Je peux vous aider à trouver un produit, vérifier sa disponibilité ou préparer votre commande.",
  instructions:
    'Réponds en 2 à 5 phrases. Propose toujours le produit le plus adapté puis une alternative si elle existe. Termine par une question utile (quantité, livraison…).',
  shop_info:
    'Livraison dans les 58 wilayas, en 24 à 72 h selon la wilaya après confirmation de la commande par téléphone. Frais de livraison selon la wilaya, confirmés par le conseiller. Paiement à la livraison ou par virement / CCP. Les prix sont en dinars algériens (DA), TTC.',
  forbidden_topics: 'Diagnostics médicaux, posologie pour un patient, prix de la concurrence, politique.',
  handoff_message: 'Je transmets votre demande à un conseiller H Dental, il vous répond très vite.',
  offline_message: 'Merci pour votre message. Un conseiller H Dental vous répond dès que possible.',
  allow_orders: true,
  show_prices: true,
  show_stock: true,
  widget_enabled: true,
  widget_color: '#1b266e',
  widget_position: 'right',
  widget_title: 'Assistance H Dental',
  widget_subtitle: 'Réponse immédiate, 7j/7',
  wa_enabled: false,
  wa_phone_number_id: '',
  wa_business_account_id: '',
  wa_verify_token: '',
  wa_graph_version: 'v21.0',
  wa_display_phone: '',
  company: '{}',
  api_key: '',
  wa_access_token: '',
  wa_app_secret: '',
};

export type AssistantConfig = typeof ASSISTANT_DEFAULTS;
export type AssistantKey = keyof AssistantConfig;

/** Assistant configuration, stored in D1 and maintained from the POS. */
@Injectable()
export class AssistantSettingsService {
  /** Short-lived cache: the POS may save new settings through another isolate at any time. */
  private cache: { at: number; config: AssistantConfig } | null = null;

  constructor(private readonly db: DbService) {}

  async all(): Promise<AssistantConfig> {
    if (this.cache && Date.now() - this.cache.at < 10_000) return this.cache.config;
    const rows = await this.db.all<{ key: string; value: string }>('SELECT key, value FROM assistant_settings');
    const stored = Object.fromEntries(rows.map((r) => [r.key, r.value]));
    const config = { ...ASSISTANT_DEFAULTS } as Record<string, unknown>;
    for (const [key, fallback] of Object.entries(ASSISTANT_DEFAULTS)) {
      if (!(key in stored)) continue;
      const raw = stored[key];
      config[key] =
        typeof fallback === 'boolean' ? ['1', 'true', 'yes'].includes(raw) : typeof fallback === 'number' ? Number(raw) || fallback : raw;
    }
    this.cache = { at: Date.now(), config: config as AssistantConfig };
    return this.cache.config;
  }

  /** Saves the given keys (unknown keys are ignored); an empty secret keeps the stored one unless `clear` lists it. */
  async save(values: Partial<Record<AssistantKey, unknown>>, clear: string[] = []): Promise<void> {
    const statements = [];
    for (const [key, value] of Object.entries(values)) {
      if (!(key in ASSISTANT_DEFAULTS) || value === undefined || value === null) continue;
      if ((ASSISTANT_SECRETS as readonly string[]).includes(key) && String(value) === '') continue;
      const text = typeof value === 'boolean' ? (value ? '1' : '0') : typeof value === 'object' ? JSON.stringify(value) : String(value);
      statements.push(
        this.db.prepare('INSERT INTO assistant_settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [key, text]),
      );
    }
    for (const key of clear) {
      if ((ASSISTANT_SECRETS as readonly string[]).includes(key)) statements.push(this.db.prepare('DELETE FROM assistant_settings WHERE key = ?', [key]));
    }
    await this.db.batch(statements);
    this.cache = null;
  }

  company(config: AssistantConfig): Record<string, string> {
    try {
      const parsed = JSON.parse(config.company || '{}');
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
      return {};
    }
  }

  /** Configuration as shown to the POS: secrets replaced by "is set" flags. */
  async forPos() {
    const config = await this.all();
    const out: Record<string, unknown> = { ...config };
    for (const key of ASSISTANT_SECRETS) {
      out[key] = undefined;
      out[`has_${key}`] = config[key] !== '';
    }
    return out;
  }
}
