import { z } from 'zod';

export const messageLimit = 1000;
export const messageLength = (value: string) => Array.from(value).length;
export const validMessage = (value: string) => /[^\s\p{C}]/u.test(value) && messageLength(value) <= messageLimit;
export const assistantLanguages = ['en', 'si', 'singlish', 'mixed'] as const;

const media = z.string().regex(/^\/backend\/api\/assistant-media\.php\?(?:cover|image)=[1-9][0-9]{0,9}$/);
const spec = z.string().max(160).nullish();
const count = z.number().int().nonnegative().nullish();
export const vehicleSchema = z.object({
  id: z.number().int().positive().max(2147483647),
  title: z.string().max(300),
  make: spec, model: spec, variant: spec, fuel_type: spec, transmission: spec,
  year: count, mileage: count, engine_cc: count,
  price: z.string().regex(/^(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/),
  priceCurrency: z.literal('LKR'), status: z.literal('available'),
  coverUrl: z.string().nullable().optional().transform(value => media.safeParse(value).data ?? null),
  galleryUrls: z.array(z.string()).max(6).optional().transform(values => (values ?? []).filter(value => media.safeParse(value).success)),
});
export const replySchema = z.object({
  requestId: z.string().regex(/^[a-f0-9]{32}$/),
  message: z.string().min(1).max(30000),
  language: z.enum(assistantLanguages),
  vehicles: z.array(vehicleSchema).max(25),
  clarificationRequired: z.boolean(),
  recommendations: z.array(z.object({
    id: z.number().int().positive().max(2147483647),
    reasons: z.array(z.string().min(1).max(240)).min(1).max(6),
  })).max(25).optional(),
  handover: z.literal(true).optional(),
  inquiryVehicleId: z.number().int().positive().max(9999999999).optional(),
  showVehicleCards: z.literal(false).optional(),
});
export type Vehicle = z.infer<typeof vehicleSchema>;
export type Reply = z.infer<typeof replySchema>;
export type ChatResponse = { reply: Reply; expired: boolean };
export interface ChatClient {
  send(message: string, signal: AbortSignal): Promise<ChatResponse>;
  reset(signal: AbortSignal): Promise<void>;
}

export class ChatError extends Error {
  constructor(message: string, readonly retryAfter = 0, readonly retryable = false, readonly requestId?: string) {
    super(message);
  }
}

export function readReply(data: unknown): Reply {
  const response = data as Partial<Reply> | null | undefined;
  const tooManyItems = (value: unknown, limit: number) => Array.isArray(value) && value.length > limit;
  if (tooManyItems(response?.vehicles, 25) || tooManyItems(response?.recommendations, 25)
    || (Array.isArray(response?.vehicles) && response.vehicles.some(car => tooManyItems(car?.galleryUrls, 6)))
    || (Array.isArray(response?.recommendations) && response.recommendations.some(row => tooManyItems(row?.reasons, 6)))) {
    throw new ChatError('The assistant returned an unreadable reply.');
  }
  const parsed = replySchema.safeParse(data);
  if (!parsed.success) throw new ChatError('The assistant returned an unreadable reply.');
  return parsed.data;
}

export function parseRetryAfter(header: string | null, now = Date.now()): number {
  if (!header) return 0;
  if (/^[0-9]+$/.test(header)) return Number(header);
  const date = Date.parse(header);
  return Number.isFinite(date) ? Math.max(0, Math.ceil((date - now) / 1000)) : 0;
}

async function request(payload: object, signal: AbortSignal): Promise<Response> {
  try {
    return await fetch('/backend/api/assistant.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal, body: JSON.stringify(payload),
    });
  } catch (error) {
    if (signal.aborted) throw error;
    throw new ChatError('The connection was lost. Check your connection and send a new message when ready.');
  }
}

async function readJson(response: Response): Promise<unknown> {
  const reader = response.body?.getReader();
  if (!reader) return null;
  const decoder = new TextDecoder('utf-8', { fatal: true });
  let bytes = 0;
  let text = '';
  try {
    for (;;) {
      const { value, done } = await reader.read();
      if (done) return JSON.parse(text + decoder.decode()) as unknown;
      bytes += value.byteLength;
      if (bytes > 128 * 1024) {
        await reader.cancel();
        return null;
      }
      text += decoder.decode(value, { stream: true });
    }
  } catch {
    return null;
  } finally {
    reader.releaseLock();
  }
}

async function checkResponse(response: Response) {
  if (response.ok) return;
  const payload = await readJson(response) as { error?: { code?: unknown; message?: unknown } } | null;
  const code = payload?.error?.code;
  const headerId = response.headers.get('X-Request-Id');
  const requestId = headerId && /^[a-f0-9]{32}$/.test(headerId) ? headerId : undefined;
  const retry = parseRetryAfter(response.headers.get('Retry-After'));
  const language = response.headers.get('X-Assistant-Response-Language');
  const localized = language === 'si' || language === 'singlish' || language === 'mixed' ? {
    si: ['දැනට ඉල්ලීම් වැඩියි. ටික වේලාවකින් නැවත උත්සාහ කරන්න.',
      'දැනට ඒ තොරතුරු පරීක්ෂා කරන්න බැහැ. ටික වේලාවකින් නැවත අහන්න හෝ අපේ විකුණුම් කණ්ඩායම අමතන්න.'],
    singlish: ['Danata requests wadi. Tika welawakin ayeth try karanna.',
      'Danata e details check karanna ba. Tika welawakin ayeth ahanna, nathnam sales team ekata katha karanna.'],
    mixed: ['දැනට requests වැඩියි. ටික වේලාවකින් ආයෙත් try කරන්න.',
      'දැනට ඒ details check කරන්න බැහැ. ටික වේලාවකින් ආයෙත් අහන්න හෝ sales team එක අමතන්න.'],
  }[language] : undefined;
  if (response.status === 429 || code === 'provider_rate_limited') {
    throw new ChatError(localized?.[0] ?? 'Too many requests. Please try again shortly.', retry || 30, true, requestId);
  }
  if (code === 'invalid_provider_response' || code === 'provider_timeout' || code === 'tool_limit') {
    const message = payload?.error?.message;
    throw new ChatError(typeof message === 'string' && message.length <= 300 && message.trim()
      ? message : 'The assistant could not complete that request.', retry, false, requestId);
  }
  if (response.status >= 500 && localized) {
    throw new ChatError(code === 'provider_budget_exhausted' ? localized[0] : localized[1], retry, false, requestId);
  }
  if (response.status === 504) throw new ChatError('The request took too long. Please try again when ready.');
  if (response.status === 413 || response.status === 422) throw new ChatError('Please check your message length and try again.');
  if (code === 'assistant_disabled' || code === 'chat_not_implemented' || code === 'provider_budget_exhausted') {
    throw new ChatError('The assistant is currently unavailable.', retry, false, requestId);
  }
  throw new ChatError('The assistant is temporarily unavailable. Please try again later.', retry, false, requestId);
}

export const phpChat: ChatClient = {
  async send(message, signal) {
    if (!validMessage(message)) throw new ChatError('Enter a message within the character limit.');
    const response = await request({ message }, signal);
    await checkResponse(response);
    return {
      reply: readReply(await readJson(response)),
      expired: response.headers.get('X-Assistant-Session-Reset') === 'expired',
    };
  },
  async reset(signal) {
    const response = await request({ action: 'reset' }, signal);
    await checkResponse(response);
    if (response.status !== 204) throw new ChatError('The conversation could not be reset.');
  },
};

export function formatExactPrice(price: string): string {
  const [whole, cents] = price.split('.');
  return 'LKR ' + whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + cents;
}
