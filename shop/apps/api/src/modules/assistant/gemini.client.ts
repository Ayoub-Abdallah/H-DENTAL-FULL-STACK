import { env } from 'cloudflare:workers';

/** Google Gemini REST client (generateContent with function calling). */
export const GEMINI_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

/** Current text models tried in order when the configured one is retired (404) or overloaded (5xx). */
export const FALLBACK_MODELS = ['gemini-flash-lite-latest', 'gemini-3.5-flash-lite', 'gemini-flash-latest'];

export type GeminiPart = Record<string, any>;
export type GeminiContent = { role: 'user' | 'model'; parts: GeminiPart[] };

export interface GeminiResult {
  parts: GeminiPart[];
  finishReason: string | null;
  tokensIn: number;
  tokensOut: number;
  blocked: string | null;
  model: string;
  retired: boolean;
}

export class GeminiError extends Error {}

function errorMessage(status: number, detail: string): string {
  if (status === 400 && /api key/i.test(detail)) return 'Clé API Gemini invalide.';
  if (status === 401 || status === 403) return 'Clé API Gemini refusée : vérifiez-la dans les réglages.';
  if (status === 404) return 'Modèle Gemini introuvable : choisissez un modèle dans la liste.';
  if (status === 429) return 'Quota Gemini atteint : réessayez plus tard ou vérifiez votre offre.';
  if (status >= 500) return 'Gemini est momentanément indisponible.';
  return `Erreur Gemini (${status}) : ${detail.slice(0, 200)}`;
}

export async function generate(
  apiKey: string,
  model: string,
  contents: GeminiContent[],
  system: string,
  functions: Record<string, any>[] = [],
  config: { temperature?: number; maxTokens?: number; timeoutMs?: number } = {},
): Promise<GeminiResult> {
  const body: Record<string, any> = {
    contents,
    systemInstruction: { parts: [{ text: system }] },
    generationConfig: { temperature: config.temperature ?? 0.4, maxOutputTokens: config.maxTokens ?? 1024, candidateCount: 1 },
  };
  if (functions.length) {
    body.tools = [{ functionDeclarations: functions }];
    body.toolConfig = { functionCallingConfig: { mode: 'AUTO' } };
  }

  const configured = (model || FALLBACK_MODELS[0]).replace(/^models\//, '');
  const candidates = [...new Set([configured, ...FALLBACK_MODELS])];
  let retired = false;
  let lastError: GeminiError | null = null;

  for (const candidate of candidates) {
    let res: Response;
    try {
      // GEMINI_BASE_URL (Worker variable) only exists for the local end-to-end tests (scripted model).
      res = await fetch(`${(env.GEMINI_BASE_URL || GEMINI_BASE_URL).replace(/\/+$/, '')}/models/${encodeURIComponent(candidate)}:generateContent`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'x-goog-api-key': apiKey },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(config.timeoutMs ?? 30_000),
      });
    } catch {
      lastError = new GeminiError("Impossible de joindre l'API Gemini (réseau ou délai dépassé).");
      continue;
    }

    const json: any = await res.json().catch(() => ({}));
    if (res.ok) {
      const candidateResult = json?.candidates?.[0] ?? {};
      return {
        parts: candidateResult?.content?.parts ?? [],
        finishReason: candidateResult?.finishReason ?? null,
        tokensIn: Number(json?.usageMetadata?.promptTokenCount ?? 0),
        tokensOut: Number(json?.usageMetadata?.candidatesTokenCount ?? 0),
        blocked: json?.promptFeedback?.blockReason ?? null,
        model: candidate,
        retired,
      };
    }

    lastError = new GeminiError(errorMessage(res.status, String(json?.error?.message ?? res.statusText)));
    // Retired / unknown model or temporary overload: try the next model. Any other error is final.
    if (res.status === 404) {
      retired ||= candidate === configured;
      continue;
    }
    if (res.status >= 500) continue;
    throw lastError;
  }
  throw lastError ?? new GeminiError('Aucun modèle Gemini disponible.');
}
