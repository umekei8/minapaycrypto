// Types for @minapay/minapay. Field lists follow /docs/api/openapi.json.

export declare const VERSION: string;
export declare const DEFAULT_BASE: string;

export type Currency = 'BTC' | 'ETH' | 'SOL' | 'XRP' | 'JPYC' | 'USDC';
export type PaymentStatus =
  | 'requires_currency' | 'awaiting_payment' | 'detected' | 'confirmed'
  | 'underpaid' | 'overpaid' | 'expired' | 'canceled' | 'failed';
export type Metadata = Record<string, string>;

export interface List<T> { object: 'list'; data: T[]; has_more: boolean; url?: string }

export interface Payment {
  id: string; object: 'payment'; status: PaymentStatus;
  amount_jpy: number; total_jpy: number; currency: Currency | null;
  crypto_amount: string | null; rate_jpy: string | null; network: string | null;
  pay_to: { address: string; destination_tag?: number | null; reference?: string } | null;
  payment_uri: string | null; received_amount: string | null;
  confirmations: { current: number; required: number | null };
  mode: 'speed' | 'normal' | 'security';
  platform_fee: { payer: 'merchant' | 'customer'; amount_jpy: number };
  refund_status: 'none' | 'pending' | 'partial' | 'full';
  description: string | null; order_id: string | null;
  expires_at: string; rate_locked_until: string | null; detected_at: string | null; confirmed_at: string | null;
  metadata: Metadata; livemode: boolean; created: string;
  transactions?: { tx_hash: string; amount: string; from: string | null; confirmations: number; detected_at: string }[];
  channel: 'api' | 'link' | 'invoice' | 'tag' | 'terminal';
  checkout_url: string | null; customer_email: string | null; success_url: string | null; cancel_url: string | null;
}

export interface PaymentCreateParams {
  amount_jpy: number; currency?: Currency; description?: string; order_id?: string; customer_email?: string;
  success_url?: string; cancel_url?: string; expires_in?: number;
  mode?: 'speed' | 'normal' | 'security'; platform_fee_payer?: 'merchant' | 'customer'; metadata?: Metadata;
}

export interface PaymentListParams {
  limit?: number; starting_after?: string; ending_before?: string; status?: PaymentStatus; currency?: Currency;
  order_id?: string; 'created[gte]'?: string | number; 'created[lt]'?: string | number;
}

export interface RequestOptions { idempotencyKey?: string }

/** Objects not typed in detail here (refunds, links, invoices, …): see openapi.json. */
export type ApiObject = Record<string, any>;

export interface Event {
  id: string; object: 'event'; type: string; api_version: string; created: string; livemode: boolean;
  data: { object: ApiObject };
}

export declare class MinaPayError extends Error {
  status: number; type: string; code: string; param?: string; requestId?: string;
}
export declare class MinaPayConnectionError extends Error {}
export declare class MinaPaySignatureError extends Error {}

interface Listable<T, P = Record<string, unknown>> {
  all(params?: P): Promise<List<T>>;
  each(params?: P): AsyncGenerator<T>;
}

export declare class MinaPay {
  constructor(apiKey: string, options?: { baseUrl?: string; timeout?: number; maxRetries?: number; fetch?: typeof fetch });
  readonly livemode: boolean;
  payments: Listable<Payment, PaymentListParams> & {
    create(params: PaymentCreateParams, opts?: RequestOptions): Promise<Payment>;
    retrieve(id: string): Promise<Payment>;
    update(id: string, params: { currency?: Currency; description?: string | null; metadata?: Record<string, string | null> }, opts?: RequestOptions): Promise<Payment>;
    cancel(id: string, opts?: RequestOptions): Promise<Payment>;
    qrSvg(id: string, options?: { size?: number; margin?: number }): Promise<string>;
  };
  refunds: Listable<ApiObject> & {
    create(paymentId: string, params: ApiObject, opts?: RequestOptions): Promise<ApiObject>;
    retrieve(id: string): Promise<ApiObject>;
    update(id: string, params: ApiObject, opts?: RequestOptions): Promise<ApiObject>;
    cancel(id: string, reason: string, opts?: RequestOptions): Promise<ApiObject>;
    forPayment(paymentId: string): Promise<List<ApiObject>>;
  };
  paymentLinks: Listable<ApiObject> & {
    create(params: ApiObject, opts?: RequestOptions): Promise<ApiObject>;
    retrieve(id: string): Promise<ApiObject>;
    deactivate(id: string, opts?: RequestOptions): Promise<ApiObject>;
  };
  invoices: Listable<ApiObject> & {
    create(params: ApiObject, opts?: RequestOptions): Promise<ApiObject>;
    retrieve(id: string): Promise<ApiObject>;
    update(id: string, params: ApiObject, opts?: RequestOptions): Promise<ApiObject>;
    delete(id: string): Promise<ApiObject>;
    finalize(id: string, opts?: RequestOptions): Promise<ApiObject>;
    send(id: string, opts?: RequestOptions): Promise<ApiObject>;
    void(id: string, opts?: RequestOptions): Promise<ApiObject>;
  };
  webhookEndpoints: {
    create(params: { url: string; enabled_events: string[]; description?: string }, opts?: RequestOptions): Promise<ApiObject>;
    retrieve(id: string): Promise<ApiObject>;
    update(id: string, params: ApiObject, opts?: RequestOptions): Promise<ApiObject>;
    delete(id: string): Promise<ApiObject>;
    rotateSecret(id: string, opts?: RequestOptions): Promise<ApiObject>;
    deliveries(id: string, params?: { limit?: number; status?: 'pending' | 'succeeded' | 'failed' }): Promise<List<ApiObject>>;
    all(): Promise<List<ApiObject>>;
  };
  events: Listable<Event, { type?: string; limit?: number; starting_after?: string }> & {
    retrieve(id: string): Promise<Event>;
    redeliver(id: string, endpointId?: string): Promise<List<ApiObject>>;
  };
  rates(): Promise<ApiObject>;
  quote(amountJpy: number, platformFeePayer?: 'merchant' | 'customer'): Promise<ApiObject>;
  summary(from: string, to: string, groupBy?: 'none' | 'day' | 'currency'): Promise<ApiObject>;
  account(): Promise<ApiObject>;
  testPayment(id: string, action: 'detect' | 'confirm' | 'expire' | 'delay' | 'fail', amount?: string): Promise<Payment>;
  paginate<T = ApiObject>(path: string, params?: Record<string, unknown>): AsyncGenerator<T>;
  request(method: string, path: string, opts?: { query?: Record<string, unknown>; body?: unknown; idempotencyKey?: string; raw?: boolean }): Promise<any>;
}

export declare const Webhook: {
  TOLERANCE: number;
  verify(payload: string | Buffer, header: string, secret: string, options?: { tolerance?: number; now?: number }): void;
  constructEvent(payload: string | Buffer, header: string, secret: string, options?: { tolerance?: number; now?: number }): Event;
};

export default MinaPay;
