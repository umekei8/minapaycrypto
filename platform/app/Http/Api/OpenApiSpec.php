<?php

namespace App\Http\Api;

use App\Models\WebhookEndpoint;
use App\Support\PaymentView;

/**
 * OpenAPI 3.1 description of the merchant API v1, served at /docs/api/openapi.json.
 * It mirrors the reference pages; ApiDocsTest checks that every v1 route is described here.
 */
class OpenApiSpec
{
    public static function build(string $server): array
    {
        $s = new self;

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'MinaPay Crypto API', 'version' => '1',
                'description' => '暗号資産決済（'.implode(' / ', PaymentView::publicCoins()).'）の加盟店API。本番キー sk_live_… とテストキー sk_test_… は同じURLで使い分けます。'
                    ."\n日時は日本時間の ISO 8601、暗号資産の数量は文字列（10進）です。作成・変更の POST は Idempotency-Key ヘッダーに対応します（イベントの再送とテスト用の操作を除く）。"
                    ."\n「オンラインのみ」プランは、オンライン初期費用の入金を確認するまで本番の決済・決済リンク・請求書の確定・Webhook 送信先の作成が 403 initial_fee_unpaid になります（テストキーは使えます）。",
            ],
            'servers' => [['url' => rtrim($server, '/')]],
            'security' => [['bearerAuth' => []]],
            'tags' => array_map(fn ($t) => ['name' => $t], ['Payments', 'Refunds', 'Payment Links', 'Invoices', 'Webhooks', 'Events', 'Reports', 'Account', 'Test']),
            'paths' => $s->paths(),
            'components' => [
                'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Authorization: Bearer sk_live_… または sk_test_…']],
                'parameters' => [
                    'Id' => ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                    'Limit' => ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20]],
                    'StartingAfter' => ['name' => 'starting_after', 'in' => 'query', 'description' => 'この ID より後（古い方）を返す', 'schema' => ['type' => 'string']],
                    'EndingBefore' => ['name' => 'ending_before', 'in' => 'query', 'description' => 'この ID より前（新しい方）を返す', 'schema' => ['type' => 'string']],
                    'IdempotencyKey' => ['name' => 'Idempotency-Key', 'in' => 'header', 'description' => '同じキーで24時間以内に再送すると、最初の応答をそのまま返します（Idempotent-Replayed: true）',
                        'schema' => ['type' => 'string', 'maxLength' => 255]],
                ],
                'responses' => [
                    'Error' => ['description' => 'エラー', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
                ],
                'schemas' => $s->schemas(),
            ],
            'webhooks' => $s->webhooks(),
        ];
    }

    // ── Paths ───────────────────────────────────────────────────────────────

    private function paths(): array
    {
        $id = ['$ref' => '#/components/parameters/Id'];
        $page = [['$ref' => '#/components/parameters/Limit'], ['$ref' => '#/components/parameters/StartingAfter']];
        $q = fn (string $name, array $schema, string $desc = '', bool $req = false) => array_filter(
            ['name' => $name, 'in' => 'query', 'required' => $req ?: null, 'description' => $desc ?: null, 'schema' => $schema], fn ($v) => $v !== null);

        return [
            '/v1/payments' => [
                'post' => $this->op('Payments', 'createPayment', '決済を作成', 'Payment', body: 'PaymentCreate', status: 201),
                'get' => $this->op('Payments', 'listPayments', '決済の一覧（新しい順）', $this->listOf('Payment'), params: [...$page,
                    ['$ref' => '#/components/parameters/EndingBefore'],
                    $q('status', ['$ref' => '#/components/schemas/PaymentStatus']), $q('currency', ['$ref' => '#/components/schemas/Currency']),
                    $q('order_id', ['type' => 'string']),
                    $q('created[gte]', ['type' => 'string'], 'Unix 秒または ISO 8601'), $q('created[lt]', ['type' => 'string'], 'Unix 秒または ISO 8601')]),
            ],
            '/v1/payments/{id}' => [
                'parameters' => [$id],
                'get' => $this->op('Payments', 'getPayment', '決済を取得（transactions を含む）', 'Payment'),
                'post' => $this->op('Payments', 'updatePayment', '決済を変更（通貨の選択、description、metadata）', 'Payment', body: 'PaymentUpdate'),
            ],
            '/v1/payments/{id}/cancel' => ['parameters' => [$id], 'post' => $this->op('Payments', 'cancelPayment', '決済を取り消す（送金の検知前だけ）', 'Payment')],
            '/v1/payments/{id}/qr' => ['parameters' => [$id], 'get' => $this->op('Payments', 'getPaymentQr', '支払いQRコード（SVG）', null,
                params: [$q('size', ['type' => 'integer', 'minimum' => 120, 'maximum' => 1024, 'default' => 320]), $q('margin', ['type' => 'integer', 'minimum' => 0, 'maximum' => 8, 'default' => 2])],
                raw: ['image/svg+xml' => ['schema' => ['type' => 'string']]])],
            '/v1/payments/{id}/refunds' => [
                'parameters' => [$id],
                'post' => $this->op('Refunds', 'createRefund', '返金を記録', 'Refund', body: 'RefundCreate', status: 201),
                'get' => $this->op('Refunds', 'listPaymentRefunds', '決済ごとの返金記録', $this->listOf('Refund')),
            ],
            '/v1/refunds' => ['get' => $this->op('Refunds', 'listRefunds', '返金記録の一覧', $this->listOf('Refund'), params: [...$page,
                $q('payment', ['type' => 'string']), $q('status', ['type' => 'string', 'enum' => ['pending', 'succeeded', 'canceled']]),
                $q('method', ['type' => 'string', 'enum' => ['crypto', 'cash', 'bank_transfer', 'other']])])],
            '/v1/refunds/{id}' => [
                'parameters' => [$id],
                'get' => $this->op('Refunds', 'getRefund', '返金記録を取得', 'Refund'),
                'post' => $this->op('Refunds', 'updateRefund', '返金記録を更新', 'Refund', body: 'RefundUpdate'),
            ],
            '/v1/refunds/{id}/cancel' => ['parameters' => [$id], 'post' => $this->op('Refunds', 'cancelRefund', '返金記録を取り消す', 'Refund',
                body: ['type' => 'object', 'required' => ['cancellation_reason'], 'properties' => ['cancellation_reason' => ['type' => 'string', 'maxLength' => 255]]])],
            '/v1/payment_links' => [
                'post' => $this->op('Payment Links', 'createPaymentLink', '決済リンクを作成', 'PaymentLink', body: 'PaymentLinkCreate', status: 201),
                'get' => $this->op('Payment Links', 'listPaymentLinks', '決済リンクの一覧', $this->listOf('PaymentLink'), params: $page),
            ],
            '/v1/payment_links/{id}' => ['parameters' => [$id], 'get' => $this->op('Payment Links', 'getPaymentLink', '決済リンクを取得（payments を含む）', 'PaymentLink')],
            '/v1/payment_links/{id}/deactivate' => ['parameters' => [$id], 'post' => $this->op('Payment Links', 'deactivatePaymentLink', '決済リンクを無効化', 'PaymentLink')],
            '/v1/invoices' => [
                'post' => $this->op('Invoices', 'createInvoice', '請求書を作成（send: true で確定・送付まで）', 'Invoice', body: 'InvoiceCreate', status: 201),
                'get' => $this->op('Invoices', 'listInvoices', '請求書の一覧', $this->listOf('Invoice'), params: [...$page,
                    $q('status', ['type' => 'string', 'enum' => ['draft', 'open', 'paid', 'void']])]),
            ],
            '/v1/invoices/{id}' => [
                'parameters' => [$id],
                'get' => $this->op('Invoices', 'getInvoice', '請求書を取得', 'Invoice'),
                'post' => $this->op('Invoices', 'updateInvoice', '下書きを変更（lines は全体を置き換え）', 'Invoice', body: 'InvoiceUpdate'),
                'delete' => $this->op('Invoices', 'deleteInvoice', '下書きを削除', 'Deleted'),
            ],
            '/v1/invoices/{id}/finalize' => ['parameters' => [$id], 'post' => $this->op('Invoices', 'finalizeInvoice', '確定（メールは送らない）', 'Invoice')],
            '/v1/invoices/{id}/send' => ['parameters' => [$id], 'post' => $this->op('Invoices', 'sendInvoice', 'メールで送付（下書きなら確定してから）', 'Invoice')],
            '/v1/invoices/{id}/void' => ['parameters' => [$id], 'post' => $this->op('Invoices', 'voidInvoice', '無効化', 'Invoice')],
            '/v1/webhook_endpoints' => [
                'post' => $this->op('Webhooks', 'createWebhookEndpoint', '送信先を作成（応答に secret を含む）', 'WebhookEndpoint', body: 'WebhookEndpointCreate', status: 201),
                'get' => $this->op('Webhooks', 'listWebhookEndpoints', '送信先の一覧', $this->listOf('WebhookEndpoint')),
            ],
            '/v1/webhook_endpoints/{id}' => [
                'parameters' => [$id],
                'get' => $this->op('Webhooks', 'getWebhookEndpoint', '送信先を取得', 'WebhookEndpoint'),
                'post' => $this->op('Webhooks', 'updateWebhookEndpoint', '送信先を変更', 'WebhookEndpoint', body: 'WebhookEndpointUpdate'),
                'delete' => $this->op('Webhooks', 'deleteWebhookEndpoint', '送信先を削除', 'Deleted'),
            ],
            '/v1/webhook_endpoints/{id}/rotate_secret' => ['parameters' => [$id], 'post' => $this->op('Webhooks', 'rotateWebhookSecret', '署名鍵の再発行（旧鍵も24時間有効）', 'WebhookEndpoint')],
            '/v1/webhook_endpoints/{id}/deliveries' => ['parameters' => [$id], 'get' => $this->op('Webhooks', 'listWebhookDeliveries', '送信履歴', $this->listOf('WebhookDelivery'),
                params: [$page[0], $q('status', ['type' => 'string', 'enum' => ['pending', 'succeeded', 'failed']])])],
            '/v1/events' => ['get' => $this->op('Events', 'listEvents', '直近30日のイベント', $this->listOf('Event'), params: [...$page, $q('type', ['type' => 'string'])])],
            '/v1/events/{id}' => ['parameters' => [$id], 'get' => $this->op('Events', 'getEvent', 'イベントを取得', 'Event')],
            '/v1/events/{id}/redeliver' => ['parameters' => [$id], 'post' => $this->op('Events', 'redeliverEvent', 'イベントを今すぐ再送', $this->listOf('WebhookDelivery'),
                body: ['type' => 'object', 'properties' => ['endpoint' => ['type' => 'string', 'description' => '送信先を1つに絞る（we_…）']]], bodyRequired: false)],
            '/v1/rates' => ['get' => $this->op('Account', 'getRates', '受け付けている通貨の参考レート', 'RateSet')],
            '/v1/quote' => ['get' => $this->op('Reports', 'getQuote', '見積もり（決済を作らずに利用料と数量の目安）', 'Quote', params: [
                $q('amount_jpy', ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000000], '', true),
                $q('platform_fee_payer', ['type' => 'string', 'enum' => ['merchant', 'customer']])])],
            '/v1/reports/summary' => ['get' => $this->op('Reports', 'getSummary', '売上集計（日本時間、最大366日）', 'ReportSummary', params: [
                $q('from', ['type' => 'string', 'format' => 'date'], '', true), $q('to', ['type' => 'string', 'format' => 'date'], '', true),
                $q('group_by', ['type' => 'string', 'enum' => ['none', 'day', 'currency'], 'default' => 'none'])])],
            '/v1/account' => ['get' => $this->op('Account', 'getAccount', '加盟店情報', 'Account')],
            '/v1/test/payments/{id}/{action}' => ['parameters' => [$id, ['name' => 'action', 'in' => 'path', 'required' => true,
                'schema' => ['type' => 'string', 'enum' => ['detect', 'confirm', 'expire', 'delay', 'fail']]]],
                'post' => $this->op('Test', 'testPaymentAction', 'テスト操作（テストキーだけ）', 'Payment',
                    body: ['type' => 'object', 'properties' => ['amount' => ['type' => 'string', 'description' => 'detect で届く数量（省略時は不足分ちょうど）']]], bodyRequired: false)],
        ];
    }

    private function op(string $tag, string $id, string $summary, string|array|null $result, string|array|null $body = null, array $params = [],
        int $status = 200, ?array $raw = null, bool $bodyRequired = true): array
    {
        $ok = ['description' => 'OK', 'headers' => [
            'Request-Id' => ['schema' => ['type' => 'string']],
            'X-RateLimit-Limit' => ['schema' => ['type' => 'integer']], 'X-RateLimit-Remaining' => ['schema' => ['type' => 'integer']],
        ]];
        $ok['content'] = $raw ?? ['application/json' => ['schema' => is_string($result) ? ['$ref' => '#/components/schemas/'.$result] : $result]];
        $op = ['tags' => [$tag], 'operationId' => $id, 'summary' => $summary];
        $idempotent = ! in_array($id, ['redeliverEvent', 'testPaymentAction'], true);
        if ($body !== null) {
            if ($idempotent) {
                $params[] = ['$ref' => '#/components/parameters/IdempotencyKey'];
            }
            $op['requestBody'] = ['required' => $bodyRequired, 'content' => ['application/json' => ['schema' => is_string($body) ? ['$ref' => '#/components/schemas/'.$body] : $body]]];
        } elseif ($idempotent && str_starts_with($id, 'create') || in_array($id, ['cancelPayment', 'deactivatePaymentLink', 'finalizeInvoice', 'sendInvoice', 'voidInvoice', 'rotateWebhookSecret'], true)) {
            $params[] = ['$ref' => '#/components/parameters/IdempotencyKey'];
        }
        if ($params) {
            $op['parameters'] = $params;
        }
        $op['responses'] = [(string) $status => $ok, '4XX' => ['$ref' => '#/components/responses/Error'], '5XX' => ['$ref' => '#/components/responses/Error']];

        return $op;
    }

    private function listOf(string $schema): array
    {
        return ['type' => 'object', 'required' => ['object', 'data', 'has_more'], 'properties' => [
            'object' => ['const' => 'list'], 'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.$schema]],
            'has_more' => ['type' => 'boolean'], 'url' => ['type' => 'string'],
        ]];
    }

    // ── Schemas ─────────────────────────────────────────────────────────────

    private function schemas(): array
    {
        $str = ['type' => 'string'];
        $nstr = ['type' => ['string', 'null']];
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $dt = ['type' => 'string', 'format' => 'date-time'];
        $ndt = ['type' => ['string', 'null'], 'format' => 'date-time'];
        $date = ['type' => 'string', 'format' => 'date'];
        $dec = ['type' => 'string', 'pattern' => '^[0-9]+(\.[0-9]+)?$', 'description' => '10進の数量（文字列）'];
        $ndec = ['type' => ['string', 'null'], 'description' => '10進の数量（文字列）'];
        $meta = ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'maxLength' => 500], 'maxProperties' => 50];
        $obj = fn (array $props, array $required = []) => array_filter(['type' => 'object', 'required' => $required ?: null, 'properties' => $props], fn ($v) => $v !== null);
        $const = fn (string $v) => ['const' => $v];
        $enum = fn (array $v) => ['type' => 'string', 'enum' => $v];
        $ref = fn (string $n) => ['$ref' => '#/components/schemas/'.$n];

        return [
            'Error' => $obj(['error' => $obj([
                'type' => $enum(['invalid_request_error', 'authentication_error', 'permission_error', 'idempotency_error', 'payment_state_error', 'rate_limit_error', 'api_error']),
                'code' => $str, 'message' => $str, 'param' => $str,
            ], ['type', 'code', 'message'])], ['error']),
            'Deleted' => $obj(['id' => $str, 'object' => $str, 'deleted' => ['const' => true]]),
            'Currency' => $enum(PaymentView::publicCoins()),
            'PaymentStatus' => $enum(['requires_currency', 'awaiting_payment', 'detected', 'confirmed', 'underpaid', 'overpaid', 'expired', 'canceled', 'failed']),
            'Payment' => $obj([
                'id' => $str + ['description' => 'pay_…'], 'object' => $const('payment'), 'status' => $ref('PaymentStatus'),
                'amount_jpy' => $int, 'total_jpy' => $int, 'currency' => ['type' => ['string', 'null'], 'enum' => [...PaymentView::publicCoins(), null]],
                'crypto_amount' => $ndec, 'rate_jpy' => $ndec, 'network' => $nstr,
                'pay_to' => ['type' => ['object', 'null'], 'properties' => ['address' => $str, 'destination_tag' => ['type' => ['integer', 'null']], 'reference' => $str]],
                'payment_uri' => $nstr, 'received_amount' => $ndec,
                'confirmations' => $obj(['current' => $int, 'required' => ['type' => ['integer', 'null'], 'description' => '通貨を選ぶまでは null']]),
                'mode' => $enum(['speed', 'normal', 'security']),
                'platform_fee' => $obj(['payer' => $enum(['merchant', 'customer']), 'amount_jpy' => $int]),
                'refund_status' => $enum(['none', 'pending', 'partial', 'full']),
                'description' => $nstr, 'order_id' => $nstr, 'expires_at' => $dt, 'rate_locked_until' => $ndt,
                'detected_at' => $ndt, 'confirmed_at' => $ndt, 'metadata' => $meta, 'livemode' => $bool, 'created' => $dt,
                'transactions' => ['type' => 'array', 'items' => $obj(['tx_hash' => $str, 'amount' => $dec, 'from' => $nstr, 'confirmations' => $int,
                    'status' => $enum(['pending', 'confirmed', 'late', 'dropped']), 'detected_at' => $dt])],
                'channel' => $enum(['api', 'link', 'invoice', 'tag', 'terminal']),
                'checkout_url' => $nstr, 'customer_email' => $nstr, 'success_url' => $nstr, 'cancel_url' => $nstr,
            ], ['id', 'object', 'status', 'amount_jpy', 'total_jpy', 'livemode']),
            'PaymentCreate' => $obj([
                'amount_jpy' => $int + ['minimum' => 1, 'maximum' => 10000000], 'currency' => $ref('Currency'),
                'description' => $str + ['maxLength' => 255], 'order_id' => $str + ['maxLength' => 64], 'customer_email' => $str + ['format' => 'email'],
                'success_url' => $str + ['format' => 'uri'], 'cancel_url' => $str + ['format' => 'uri'],
                'expires_in' => $int + ['minimum' => 300, 'maximum' => 86400, 'default' => 3600],
                'mode' => $enum(['speed', 'normal', 'security']), 'platform_fee_payer' => $enum(['merchant', 'customer']), 'metadata' => $meta,
            ], ['amount_jpy']),
            'PaymentUpdate' => $obj([
                'currency' => $ref('Currency'), 'description' => $nstr + ['maxLength' => 255],
                'metadata' => ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'null']], 'description' => '既存の metadata にまとめます。null または "" のキーは削除'],
            ]),
            'Refund' => $obj([
                'id' => $str + ['description' => 'RF-…'], 'object' => $const('refund'), 'payment' => $str,
                'status' => $enum(['pending', 'succeeded', 'canceled']), 'amount_jpy' => $int, 'scope' => $enum(['full', 'partial']),
                'method' => $enum(['crypto', 'cash', 'bank_transfer', 'other']),
                'crypto' => ['type' => ['object', 'null'], 'properties' => ['currency' => $ref('Currency'), 'amount' => $dec, 'to_address' => $nstr, 'tx_hash' => $nstr]],
                'chain_verification' => ['type' => ['object', 'null'], 'properties' => ['status' => $enum(['pending', 'matched', 'mismatch', 'not_found']), 'checked_at' => $ndt]],
                'reason' => $enum(['requested_by_customer', 'defective', 'overpayment', 'duplicate', 'late_payment', 'other']),
                'memo' => $nstr, 'notify_customer' => $bool, 'customer_notified_at' => $ndt, 'metadata' => $meta,
                'created_by' => $enum(['api', 'dashboard']), 'livemode' => $bool, 'cancellation_reason' => $nstr,
                'refunded_at' => ['type' => ['string', 'null']], 'created' => $dt, 'updated' => $dt,
            ], ['id', 'object', 'payment', 'status', 'amount_jpy']),
            'RefundCreate' => $obj([
                'amount_jpy' => $int + ['minimum' => 1, 'maximum' => 10000000], 'method' => $enum(['crypto', 'cash', 'bank_transfer', 'other']),
                'crypto' => $obj(['currency' => $ref('Currency'), 'amount' => $dec, 'to_address' => $str, 'tx_hash' => $str]),
                'status' => $enum(['pending', 'succeeded']), 'reason' => $enum(['requested_by_customer', 'defective', 'overpayment', 'duplicate', 'late_payment', 'other']),
                'refunded_at' => $date, 'memo' => $str + ['maxLength' => 2000], 'notify_customer' => $bool, 'metadata' => $meta,
            ], ['amount_jpy', 'method']),
            'RefundUpdate' => $obj([
                'status' => $enum(['pending', 'succeeded']), 'amount_jpy' => $int, 'crypto' => $obj(['currency' => $ref('Currency'), 'amount' => $dec, 'to_address' => $str, 'tx_hash' => $str]),
                'reason' => $str, 'memo' => $str, 'refunded_at' => $date, 'notify_customer' => $bool, 'metadata' => $meta,
            ]),
            'PaymentLink' => $obj([
                'id' => $str + ['description' => 'plink_…'], 'object' => $const('payment_link'), 'number' => $str, 'url' => $str,
                'status' => $enum(['active', 'paying', 'completed', 'expired', 'deactivated']), 'amount_jpy' => $int, 'description' => $str,
                'reusable' => $bool, 'completed_count' => $int, 'customer_email' => $nstr, 'customer_name' => $nstr,
                'honorific' => ['type' => ['string', 'null'], 'enum' => ['様', '御中', null]], 'locale' => $enum(['ja', 'en']), 'message' => $nstr, 'metadata' => $meta,
                'expires_at' => $ndt, 'sent_at' => $ndt, 'livemode' => $bool, 'created' => $dt,
                'payments' => ['type' => 'array', 'items' => $ref('Payment'), 'description' => '1件取得のときだけ'],
            ], ['id', 'object', 'status', 'amount_jpy', 'url']),
            'PaymentLinkCreate' => $obj([
                'amount_jpy' => $int + ['minimum' => 1, 'maximum' => 10000000], 'description' => $str + ['maxLength' => 100],
                'reusable' => $bool, 'expires_at' => $dt, 'customer_email' => $str + ['format' => 'email'],
                'customer_name' => $str + ['maxLength' => 100], 'honorific' => $enum(['様', '御中']), 'locale' => $enum(['ja', 'en']), 'message' => $str + ['maxLength' => 1000], 'metadata' => $meta,
            ], ['amount_jpy', 'description']),
            'InvoiceLine' => $obj(['description' => $str + ['maxLength' => 100], 'quantity' => $int + ['minimum' => 1, 'maximum' => 99999],
                'unit_amount_jpy' => $int, 'tax_rate' => $enum(['10', '8', '0'])], ['description', 'quantity', 'unit_amount_jpy', 'tax_rate']),
            'InvoiceCustomer' => $obj(['name' => $str + ['maxLength' => 100], 'honorific' => $enum(['御中', '様']), 'contact' => $nstr + ['maxLength' => 60],
                'email' => $str + ['format' => 'email'], 'address' => $nstr + ['maxLength' => 200], 'locale' => $enum(['ja', 'en'])], ['name', 'email']),
            'Invoice' => $obj([
                'id' => $str + ['description' => 'inv_…'], 'object' => $const('invoice'), 'number' => $nstr, 'status' => $enum(['draft', 'open', 'paid', 'void']),
                'past_due' => $bool, 'title' => $str, 'customer' => $ref('InvoiceCustomer'), 'lines' => ['type' => 'array', 'items' => $ref('InvoiceLine')],
                'prices_include_tax' => $bool, 'subtotal_jpy' => $int,
                'tax' => ['type' => 'array', 'items' => $obj(['rate' => $str, 'base_jpy' => $int, 'tax_jpy' => $int])], 'total_jpy' => $int,
                'issued_on' => ['type' => ['string', 'null'], 'format' => 'date'], 'due_date' => $date, 'hosted_invoice_url' => $nstr,
                'payment' => $nstr, 'notes' => $nstr, 'registration_number' => $nstr, 'metadata' => $meta, 'livemode' => $bool,
                'sent_at' => $ndt, 'voided_at' => $ndt, 'created' => $dt,
            ], ['id', 'object', 'status', 'total_jpy']),
            'InvoiceCreate' => $obj([
                'customer' => $ref('InvoiceCustomer'), 'lines' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => $ref('InvoiceLine')],
                'due_date' => $date, 'title' => $str, 'prices_include_tax' => $bool, 'issued_on' => $date,
                'registration_number' => $str + ['pattern' => '^T[0-9]{13}$'], 'notes' => $str + ['maxLength' => 1000], 'send' => $bool, 'metadata' => $meta,
            ], ['customer', 'lines', 'due_date']),
            'InvoiceUpdate' => $obj([
                'customer' => $ref('InvoiceCustomer'), 'lines' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => $ref('InvoiceLine')],
                'due_date' => $date, 'title' => $str, 'prices_include_tax' => $bool, 'issued_on' => $date,
                'registration_number' => $str, 'notes' => $str, 'metadata' => $meta,
            ]),
            'WebhookEndpoint' => $obj([
                'id' => $str + ['description' => 'we_…'], 'object' => $const('webhook_endpoint'), 'url' => $str, 'description' => $nstr,
                'enabled_events' => ['type' => 'array', 'items' => $str], 'status' => $enum(['enabled', 'disabled']),
                'disabled_reason' => ['type' => ['string', 'null'], 'enum' => ['manual', 'failing', null]], 'failing_since' => $ndt,
                'previous_secret_expires_at' => $ndt, 'secret' => $str + ['description' => 'whsec_…（作成・再発行の応答だけ）'],
                'livemode' => $bool, 'created' => $dt, 'updated' => $dt,
            ], ['id', 'object', 'url', 'enabled_events', 'status']),
            'WebhookEndpointCreate' => $obj(['url' => $str + ['format' => 'uri', 'description' => 'https のみ'],
                'enabled_events' => ['type' => 'array', 'items' => $str, 'description' => '["*"] ですべて'], 'description' => $str], ['url', 'enabled_events']),
            'WebhookEndpointUpdate' => $obj(['url' => $str + ['format' => 'uri'], 'enabled_events' => ['type' => 'array', 'items' => $str],
                'description' => $nstr, 'disabled' => $bool]),
            'WebhookDelivery' => $obj([
                'id' => $str + ['description' => 'whd_…'], 'object' => $const('webhook_delivery'), 'event' => $str, 'type' => $str,
                'status' => $enum(['pending', 'succeeded', 'failed']), 'attempts' => $int, 'response_status' => ['type' => ['integer', 'null']],
                'error' => $nstr, 'duration_ms' => ['type' => ['integer', 'null']], 'last_attempt_at' => $ndt, 'next_attempt_at' => $ndt, 'created' => $dt,
            ]),
            'Event' => $obj([
                'id' => $str + ['description' => 'evt_…'], 'object' => $const('event'), 'type' => $enum(array_keys(WebhookEndpoint::EVENTS)),
                'api_version' => $str, 'created' => $dt, 'livemode' => $bool,
                'data' => $obj(['object' => ['oneOf' => [$ref('Payment'), $ref('Refund'), $ref('Invoice')]]]),
            ], ['id', 'object', 'type', 'created', 'livemode', 'data']),
            'RateSet' => $obj(['object' => $const('rate_set'), 'base' => $const('JPY'),
                'rates' => ['type' => 'object', 'additionalProperties' => ['type' => ['object', 'null'], 'properties' => ['rate_jpy' => $dec, 'sources' => ['type' => 'array', 'items' => $str]]]],
                'as_of' => $dt]),
            'Quote' => $obj(['object' => $const('quote'), 'amount_jpy' => $int,
                'platform_fee' => $obj(['payer' => $enum(['merchant', 'customer']), 'amount_jpy' => $int]), 'total_jpy' => $int,
                'currencies' => ['type' => 'object', 'additionalProperties' => ['type' => ['object', 'null'],
                    'properties' => ['rate_jpy' => $dec, 'crypto_amount' => $dec, 'network' => $nstr]]],
                'note' => $str, 'as_of' => $dt, 'livemode' => $bool]),
            'SummaryTotals' => $obj(['count' => $int, 'amount_jpy' => $int, 'total_jpy' => $int, 'platform_fee_jpy' => $int,
                'received' => ['type' => 'object', 'additionalProperties' => $dec],
                'date' => $date + ['description' => 'group_by=day のとき'], 'currency' => $str + ['description' => 'group_by=currency のとき']]),
            'ReportSummary' => $obj(['object' => $const('report.summary'), 'from' => $date, 'to' => $date, 'timezone' => $const('Asia/Tokyo'),
                'totals' => $ref('SummaryTotals'), 'refunds' => $obj(['count' => $int, 'amount_jpy' => $int]),
                'group_by' => $enum(['none', 'day', 'currency']), 'groups' => ['type' => 'array', 'items' => $ref('SummaryTotals')], 'livemode' => $bool]),
            'Account' => $obj(['object' => $const('account'), 'id' => $str, 'store_name' => $str, 'status' => $enum(['active', 'suspended']),
                'mode' => $enum(['speed', 'normal', 'security']), 'platform_fee_payer' => $enum(['merchant', 'customer']),
                'currencies' => ['type' => 'array', 'items' => $ref('Currency')], 'livemode' => $bool]),
        ];
    }

    /** Webhooks sent to the merchant (POST with MinaPay-Signature: t=…,v1=…). */
    private function webhooks(): array
    {
        $out = [];
        foreach (WebhookEndpoint::EVENTS as $type => $label) {
            $out[$type] = ['post' => [
                'operationId' => 'on'.str_replace(' ', '', ucwords(str_replace(['.', '_'], ' ', $type))),
                'summary' => $label,
                'description' => 'MinaPay-Signature ヘッダー（t=タイムスタンプ,v1=HMAC-SHA256(t + "." + 本文, whsec_…)）で検証してください。2xx を返さないと再送します。',
                'parameters' => [['name' => 'MinaPay-Signature', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string']]],
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Event']]]],
                'responses' => ['200' => ['description' => '受け取り']],
            ]];
        }

        return $out;
    }
}
