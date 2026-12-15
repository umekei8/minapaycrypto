// Client for the MinaPay Crypto merchant API v1 (Node.js 18+, no dependencies).
//
//   import { MinaPay } from '@minapay/minapay';
//   const mp = new MinaPay(process.env.MINAPAY_SECRET_KEY);
//   const payment = await mp.payments.create({ amount_jpy: 5500, order_id: '10023' });
//   res.redirect(payment.checkout_url);
//
// Every POST carries an Idempotency-Key (generated when not given), so a request that failed on
// the network is retried safely. Responses are the API's JSON objects as they are.

import { createHmac, randomBytes, timingSafeEqual } from 'node:crypto';

export const VERSION = '1.0.0';
export const DEFAULT_BASE = 'https://api.minapay-crypto.com';

/** An error answered by the API: {"error": {type, code, message, param}}. */
export class MinaPayError extends Error {
  constructor(message, { status, type, code, param, requestId } = {}) {
    super(message);
    this.name = 'MinaPayError';
    this.status = status;
    this.type = type;
    this.code = code;
    this.param = param;
    this.requestId = requestId;
  }
}

/** The API could not be reached (after the retries). */
export class MinaPayConnectionError extends Error {
  constructor(message, cause) {
    super(message, { cause });
    this.name = 'MinaPayConnectionError';
  }
}

/** A webhook whose MinaPay-Signature does not match, or that is too old. */
export class MinaPaySignatureError extends Error {
  constructor(message) {
    super(message);
    this.name = 'MinaPaySignatureError';
  }
}

const enc = encodeURIComponent;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/** Query string with bracket keys kept literal-safe (created[gte] → created%5Bgte%5D). */
function query(params = {}) {
  const parts = Object.entries(params)
    .filter(([, v]) => v !== undefined && v !== null)
    .map(([k, v]) => `${enc(k)}=${enc(String(v))}`);
  return parts.length ? `?${parts.join('&')}` : '';
}

export class MinaPay {
  /**
   * @param {string} apiKey sk_live_… or sk_test_…
   * @param {{baseUrl?: string, timeout?: number, maxRetries?: number, fetch?: typeof fetch}} [options]
   *        baseUrl: e.g. https://staging.minapay-crypto.com/api for staging (the part before /v1).
   */
  constructor(apiKey, options = {}) {
    if (!/^sk_(live|test)_/.test(apiKey ?? '')) throw new Error('API key must start with sk_live_ or sk_test_.');
    this.apiKey = apiKey;
    this.baseUrl = (options.baseUrl ?? DEFAULT_BASE).replace(/\/+$/, '');
    this.timeout = options.timeout ?? 30000;
    this.maxRetries = options.maxRetries ?? 2;
    this.fetch = options.fetch ?? globalThis.fetch;

    const c = this;
    const list = (path) => ({
      all: (params) => c.request('GET', path, { query: params }),
      each: (params) => c.paginate(path, params),
    });
    const post = (path, body, opts) => c.request('POST', path, { body, ...opts });

    this.payments = {
      create: (params, opts) => post('/v1/payments', params, opts),
      retrieve: (id) => c.request('GET', `/v1/payments/${enc(id)}`),
      update: (id, params, opts) => post(`/v1/payments/${enc(id)}`, params, opts),
      cancel: (id, opts) => post(`/v1/payments/${enc(id)}/cancel`, {}, opts),
      qrSvg: (id, { size = 320, margin = 2 } = {}) => c.request('GET', `/v1/payments/${enc(id)}/qr`, { query: { size, margin }, raw: true }),
      ...list('/v1/payments'),
    };
    this.refunds = {
      create: (paymentId, params, opts) => post(`/v1/payments/${enc(paymentId)}/refunds`, params, opts),
      retrieve: (id) => c.request('GET', `/v1/refunds/${enc(id)}`),
      update: (id, params, opts) => post(`/v1/refunds/${enc(id)}`, params, opts),
      cancel: (id, reason, opts) => post(`/v1/refunds/${enc(id)}/cancel`, { cancellation_reason: reason }, opts),
      forPayment: (paymentId) => c.request('GET', `/v1/payments/${enc(paymentId)}/refunds`),
      ...list('/v1/refunds'),
    };
    this.paymentLinks = {
      create: (params, opts) => post('/v1/payment_links', params, opts),
      retrieve: (id) => c.request('GET', `/v1/payment_links/${enc(id)}`),
      deactivate: (id, opts) => post(`/v1/payment_links/${enc(id)}/deactivate`, {}, opts),
      ...list('/v1/payment_links'),
    };
    this.invoices = {
      create: (params, opts) => post('/v1/invoices', params, opts),
      retrieve: (id) => c.request('GET', `/v1/invoices/${enc(id)}`),
      update: (id, params, opts) => post(`/v1/invoices/${enc(id)}`, params, opts),
      delete: (id) => c.request('DELETE', `/v1/invoices/${enc(id)}`),
      finalize: (id, opts) => post(`/v1/invoices/${enc(id)}/finalize`, {}, opts),
      send: (id, opts) => post(`/v1/invoices/${enc(id)}/send`, {}, opts),
      void: (id, opts) => post(`/v1/invoices/${enc(id)}/void`, {}, opts),
      ...list('/v1/invoices'),
    };
    this.webhookEndpoints = {
      create: (params, opts) => post('/v1/webhook_endpoints', params, opts),
      retrieve: (id) => c.request('GET', `/v1/webhook_endpoints/${enc(id)}`),
      update: (id, params, opts) => post(`/v1/webhook_endpoints/${enc(id)}`, params, opts),
      delete: (id) => c.request('DELETE', `/v1/webhook_endpoints/${enc(id)}`),
      rotateSecret: (id, opts) => post(`/v1/webhook_endpoints/${enc(id)}/rotate_secret`, {}, opts),
      deliveries: (id, params) => c.request('GET', `/v1/webhook_endpoints/${enc(id)}/deliveries`, { query: params }),
      all: () => c.request('GET', '/v1/webhook_endpoints'),
    };
    this.events = {
      retrieve: (id) => c.request('GET', `/v1/events/${enc(id)}`),
      redeliver: (id, endpointId) => post(`/v1/events/${enc(id)}/redeliver`, endpointId ? { endpoint: endpointId } : {}),
      ...list('/v1/events'),
    };
  }

  get livemode() {
    return this.apiKey.startsWith('sk_live_');
  }

  rates() { return this.request('GET', '/v1/rates'); }

  /** The fee and the amount per currency before a payment exists. */
  quote(amountJpy, platformFeePayer) {
    return this.request('GET', '/v1/quote', { query: { amount_jpy: amountJpy, platform_fee_payer: platformFeePayer } });
  }

  /** Sales summary; from / to are YYYY-MM-DD in Japan time. groupBy: none, day, currency. */
  summary(from, to, groupBy = 'none') {
    return this.request('GET', '/v1/reports/summary', { query: { from, to, group_by: groupBy } });
  }

  account() { return this.request('GET', '/v1/account'); }

  /** Test keys only: detect, confirm, expire, delay. */
  testPayment(id, action, amount) {
    return this.request('POST', `/v1/test/payments/${enc(id)}/${enc(action)}`, { body: amount === undefined ? {} : { amount } });
  }

  /** Every item of a list endpoint, page by page. */
  async *paginate(path, params = {}) {
    let p = { ...params };
    for (;;) {
      const page = await this.request('GET', path, { query: p });
      yield* page.data;
      if (!page.has_more || page.data.length === 0) return;
      p = { ...p, starting_after: page.data[page.data.length - 1].id };
    }
  }

  /**
   * @param {string} method
   * @param {string} path
   * @param {{query?: object, body?: object, idempotencyKey?: string, raw?: boolean}} [opts]
   */
  async request(method, path, opts = {}) {
    const url = this.baseUrl + path + query(opts.query);
    const headers = {
      Authorization: `Bearer ${this.apiKey}`,
      Accept: opts.raw ? '*/*' : 'application/json',
      'User-Agent': `minapay-node/${VERSION} node/${process.versions.node}`,
    };
    let body;
    if (method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      headers['Idempotency-Key'] = opts.idempotencyKey ?? randomBytes(16).toString('hex');
      body = JSON.stringify(opts.body ?? {});
    }

    let res;
    for (let attempt = 0; ; attempt++) {
      try {
        res = await this.fetch(url, { method, headers, body, signal: AbortSignal.timeout(this.timeout) });
      } catch (e) {
        if (attempt >= this.maxRetries) throw new MinaPayConnectionError(`Could not reach the MinaPay API: ${e.message}`, e);
        await sleep(this.backoff(attempt));
        continue;
      }
      if ((res.status === 429 || res.status >= 500) && attempt < this.maxRetries) {
        await sleep(this.backoff(attempt, res.headers.get('retry-after')));
        continue;
      }
      break;
    }

    const text = await res.text();
    if (res.ok && opts.raw) return text;
    let data = null;
    try { data = JSON.parse(text); } catch { /* not JSON */ }
    if (res.ok && data && typeof data === 'object') return data;
    const err = data?.error ?? {};
    throw new MinaPayError(err.message ?? `HTTP ${res.status}`, {
      status: res.status, type: err.type ?? 'api_error', code: err.code ?? 'unknown', param: err.param, requestId: res.headers.get('request-id') ?? undefined,
    });
  }

  backoff(attempt, retryAfter) {
    if (retryAfter && /^\d+$/.test(retryAfter)) return Math.min(Number(retryAfter), 10) * 1000;
    return 500 * 2 ** attempt + Math.floor(Math.random() * 250);
  }
}

/**
 * Webhook verification. The header is "t=<unix time>,v1=<hex>[,v1=<hex>]";
 * v1 = HMAC-SHA256 of "<t>.<raw body>" with the endpoint's whsec_… secret.
 * Pass the raw body (Buffer or string), not a re-serialized object.
 */
export const Webhook = {
  TOLERANCE: 300,

  verify(payload, header, secret, { tolerance = 300, now = Math.floor(Date.now() / 1000) } = {}) {
    const raw = Buffer.isBuffer(payload) ? payload : Buffer.from(String(payload), 'utf8');
    let t = null;
    const sigs = [];
    for (const part of String(header ?? '').split(',')) {
      const i = part.indexOf('=');
      const k = part.slice(0, i).trim();
      const v = part.slice(i + 1).trim();
      if (k === 't' && /^\d+$/.test(v)) t = Number(v);
      else if (k === 'v1') sigs.push(v);
    }
    if (t === null || sigs.length === 0) throw new MinaPaySignatureError('MinaPay-Signature header is missing or malformed.');
    if (tolerance > 0 && Math.abs(now - t) > tolerance) throw new MinaPaySignatureError('The webhook is too old (timestamp outside the tolerance).');
    const expected = createHmac('sha256', secret).update(`${t}.`).update(raw).digest();
    const ok = sigs.some((s) => {
      const b = Buffer.from(s, 'hex');
      return b.length === expected.length && timingSafeEqual(b, expected);
    });
    if (!ok) throw new MinaPaySignatureError('No signature matches the secret.');
  },

  constructEvent(payload, header, secret, options) {
    this.verify(payload, header, secret, options);
    const event = JSON.parse(Buffer.isBuffer(payload) ? payload.toString('utf8') : String(payload));
    if (event?.object !== 'event') throw new MinaPaySignatureError('The webhook body is not an event.');
    return event;
  },
};

export default MinaPay;
