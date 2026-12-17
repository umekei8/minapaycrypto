<?php

namespace App\Http\Api\Docs;

use App\Services\Webhooks\Events;

/**
 * Example objects shown in the API reference. ApiReferenceTest checks every example against openapi.json,
 * so an example cannot describe a field the API does not send.
 */
class ApiExamples
{
    public static function get(string $key, string $base): mixed
    {
        $host = preg_replace('#/api$#', '', rtrim($base, '/'));
        if (str_starts_with($key, 'list:')) {
            [$name, $path] = explode('|', substr($key, 5)) + [1 => ''];

            return ['object' => 'list', 'data' => [self::get($name, $base)], 'has_more' => false, 'url' => $path];
        }

        return match ($key) {
            'Payment' => self::payment($host, 'requires_currency'),
            'Payment@awaiting' => self::payment($host, 'awaiting_payment'),
            'Payment@confirmed' => self::payment($host, 'confirmed'),
            'Payment@canceled' => self::payment($host, 'canceled'),
            'Payment@detected' => self::payment($host, 'detected'),
            'Refund' => self::refund(),
            'Refund@canceled' => ['status' => 'canceled', 'cancellation_reason' => '記録の誤り（金額違い）'] + self::refund(),
            'PaymentLink' => self::link($host),
            'PaymentLink@deactivated' => ['status' => 'deactivated'] + self::link($host),
            'Invoice' => self::invoice($host, 'open'),
            'Invoice@draft' => self::invoice($host, 'draft'),
            'Invoice@void' => self::invoice($host, 'void'),
            'WebhookEndpoint' => self::endpoint(true),
            'WebhookEndpoint@plain' => self::endpoint(false),
            'WebhookDelivery' => self::delivery(),
            'Event' => self::event($host),
            'Deleted@invoice' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd', 'object' => 'invoice', 'deleted' => true],
            'Deleted@webhook_endpoint' => ['id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc', 'object' => 'webhook_endpoint', 'deleted' => true],
            'RateSet' => [
                'object' => 'rate_set', 'base' => 'JPY',
                'rates' => [
                    'BTC' => ['rate_jpy' => '14552300', 'sources' => ['bitflyer', 'coincheck', 'bitbank']],
                    'ETH' => ['rate_jpy' => '538210', 'sources' => ['bitflyer', 'coincheck', 'bitbank']],
                    'SOL' => ['rate_jpy' => '31250.5', 'sources' => ['coincheck', 'bitbank']],
                    'XRP' => ['rate_jpy' => '338.12', 'sources' => ['bitflyer', 'coincheck', 'bitbank']],
                    'JPYC' => ['rate_jpy' => '1', 'sources' => ['fixed']],
                ],
                'as_of' => '2026-12-08T14:00:00+09:00',
            ],
            'Quote' => [
                'object' => 'quote', 'amount_jpy' => 5500,
                'platform_fee' => ['payer' => 'merchant', 'amount_jpy' => 0], 'total_jpy' => 5500,
                'currencies' => [
                    'BTC' => ['rate_jpy' => '14552300', 'crypto_amount' => '0.00037795', 'network' => 'bitcoin'],
                    'ETH' => ['rate_jpy' => '538210', 'crypto_amount' => '0.010219', 'network' => 'ethereum'],
                    'XRP' => ['rate_jpy' => '338.12', 'crypto_amount' => '16.266', 'network' => 'xrpl'],
                    'JPYC' => ['rate_jpy' => '1', 'crypto_amount' => '5500', 'network' => 'ethereum'],
                ],
                'note' => '目安です。実際の決済では、通貨を選んだ時点のレートで数量が決まり、送金を見分けるための端数が付きます。',
                'as_of' => '2026-12-08T14:00:00+09:00', 'livemode' => true,
            ],
            'ReportSummary' => [
                'object' => 'report.summary', 'from' => '2026-12-01', 'to' => '2026-12-31', 'timezone' => 'Asia/Tokyo',
                'totals' => ['count' => 42, 'amount_jpy' => 315000, 'total_jpy' => 315000, 'platform_fee_jpy' => 3150, 'received' => ['BTC' => '0.0123', 'XRP' => '410.5']],
                'refunds' => ['count' => 1, 'amount_jpy' => 5000],
                'group_by' => 'day',
                'groups' => [
                    ['date' => '2026-12-01', 'count' => 3, 'amount_jpy' => 16500, 'total_jpy' => 16500, 'platform_fee_jpy' => 165, 'received' => ['BTC' => '0.00113']],
                ],
                'livemode' => true,
            ],
            'Account' => [
                'object' => 'account', 'id' => 'M-0231', 'store_name' => 'みなペイ商店', 'status' => 'active', 'mode' => 'normal',
                'platform_fee_payer' => 'merchant', 'currencies' => ['BTC', 'ETH', 'XRP', 'JPYC'], 'livemode' => true,
            ],
            'Error' => ['error' => ['type' => 'invalid_request_error', 'code' => 'invalid_amount', 'message' => '金額は1円以上、10,000,000円以下で指定してください。', 'param' => 'amount_jpy']],
            default => throw new \InvalidArgumentException("No example named {$key}"),
        };
    }

    private static function payment(string $host, string $status): array
    {
        $chosen = $status !== 'requires_currency' && $status !== 'canceled';
        $p = [
            'id' => 'pay_3fQ9xKc2LmT8xVwN7aRb', 'object' => 'payment', 'status' => $status,
            'amount_jpy' => 5500, 'total_jpy' => 5500,
            'currency' => $chosen ? 'BTC' : null,
            'crypto_amount' => $chosen ? '0.00037811' : null,
            'rate_jpy' => $chosen ? '14552300' : null,
            'network' => $chosen ? 'bitcoin' : null,
            'pay_to' => $chosen ? ['address' => 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh'] : null,
            'payment_uri' => $chosen ? 'bitcoin:bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh?amount=0.00037811' : null,
            'received_amount' => in_array($status, ['detected', 'confirmed'], true) ? '0.00037811' : null,
            'confirmations' => ['current' => $status === 'confirmed' ? 1 : 0, 'required' => $chosen ? 1 : null],
            'mode' => 'normal',
            'platform_fee' => ['payer' => 'merchant', 'amount_jpy' => 0],
            'refund_status' => 'none',
            'description' => 'オリジナルTシャツ（白・M）',
            'order_id' => '10023',
            'expires_at' => $chosen ? '2026-12-08T14:17:00+09:00' : '2026-12-08T15:02:00+09:00',
            'rate_locked_until' => $chosen ? '2026-12-08T14:17:00+09:00' : null,
            'detected_at' => in_array($status, ['detected', 'confirmed'], true) ? '2026-12-08T14:05:41+09:00' : null,
            'confirmed_at' => $status === 'confirmed' ? '2026-12-08T14:14:02+09:00' : null,
            'metadata' => ['cart_id' => 'c_88123'],
            'livemode' => true,
            'created' => '2026-12-08T14:02:00+09:00',
            'transactions' => in_array($status, ['detected', 'confirmed'], true) ? [[
                'tx_hash' => '9b1c4e0f3a7d2b6c8e5f1a0d4c7b3e9f2a6d8c1b5e0f4a7d3c9b2e6f8a1d5c0e',
                'amount' => '0.00037811', 'from' => 'bc1q9h7garjr4kxsd7jg0v5u3pc8yq6r2gfh0n5ewx',
                'confirmations' => $status === 'confirmed' ? 1 : 0, 'status' => $status === 'confirmed' ? 'confirmed' : 'pending', 'detected_at' => '2026-12-08T14:05:41+09:00',
            ]] : [],
            'channel' => 'api',
            'checkout_url' => route('pay.show', 'pay_3fQ9xKc2LmT8xVwN7aRb'),
            'customer_email' => 'taro@example.com',
            'success_url' => 'https://shop.example.com/thanks',
            'cancel_url' => 'https://shop.example.com/cart',
        ];

        return $p;
    }

    private static function refund(): array
    {
        return [
            'id' => 'RF-0007', 'object' => 'refund', 'payment' => 'pay_3fQ9xKc2LmT8xVwN7aRb', 'status' => 'succeeded',
            'amount_jpy' => 5500, 'scope' => 'full', 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.00037811', 'to_address' => 'bc1q9h7garjr4kxsd7jg0v5u3pc8yq6r2gfh0n5ewx',
                'tx_hash' => '4e2a9c7b1d5f3e8a0c6b2d9f7e1a3c5b8d0f2e4a6c9b1d3f5e7a0c2b4d6f8e1a'],
            'chain_verification' => ['status' => 'matched', 'checked_at' => '2026-12-09T10:12:30+09:00'],
            'reason' => 'requested_by_customer', 'memo' => 'サイズ違いのため返品', 'notify_customer' => true,
            'customer_notified_at' => '2026-12-09T10:00:05+09:00', 'metadata' => [], 'created_by' => 'api', 'livemode' => true,
            'cancellation_reason' => null, 'refunded_at' => '2026-12-09',
            'created' => '2026-12-09T10:00:00+09:00', 'updated' => '2026-12-09T10:12:30+09:00',
        ];
    }

    private static function link(string $host): array
    {
        return [
            'id' => 'plink_8Hk2Vb6QnR1sTq4xLm2C', 'object' => 'payment_link', 'number' => 'L-0123',
            'url' => route('pay.link', '9fKq2mXv7TbWc4Lp8sNd1zYh'), 'status' => 'active', 'amount_jpy' => 12000, 'description' => '12月分 レッスン料',
            'reusable' => false, 'completed_count' => 0, 'customer_email' => 'hanako@example.com', 'customer_name' => '山田 花子',
            'honorific' => '様', 'locale' => 'ja', 'message' => 'いつもありがとうございます。', 'metadata' => [],
            'expires_at' => '2026-12-15T14:00:00+09:00', 'sent_at' => '2026-12-08T14:00:02+09:00', 'livemode' => true,
            'created' => '2026-12-08T14:00:00+09:00',
        ];
    }

    private static function invoice(string $host, string $status): array
    {
        $open = $status !== 'draft';

        return [
            'id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd', 'object' => 'invoice', 'number' => $open ? 'MP-INV-0042' : null, 'status' => $status,
            'past_due' => false, 'title' => '請求書',
            'customer' => ['name' => '株式会社サンプル', 'honorific' => '御中', 'contact' => '経理部 佐藤様', 'email' => 'billing@example.co.jp', 'address' => '東京都千代田区丸の内1-1-1', 'locale' => 'ja'],
            'lines' => [
                ['description' => 'Web制作（12月分）', 'quantity' => 1, 'unit_amount_jpy' => 100000, 'tax_rate' => '10'],
                ['description' => '保守費', 'quantity' => 2, 'unit_amount_jpy' => 5000, 'tax_rate' => '10'],
            ],
            'prices_include_tax' => false, 'subtotal_jpy' => 110000,
            'tax' => [['rate' => '10', 'base_jpy' => 110000, 'tax_jpy' => 11000]], 'total_jpy' => 121000,
            'issued_on' => $open ? '2026-12-08' : null, 'due_date' => '2026-12-31',
            'hosted_invoice_url' => $status === 'open' ? route('pay.invoice', 'Xa81mQ4pVzRt6nKb2wJc9eLs') : null,
            'payment' => null, 'notes' => 'お振込手数料はご負担ください。', 'registration_number' => 'T1234567890123',
            'metadata' => [], 'livemode' => true,
            'sent_at' => $status === 'open' ? '2026-12-08T14:00:03+09:00' : null,
            'voided_at' => $status === 'void' ? '2026-12-10T09:30:00+09:00' : null,
            'created' => '2026-12-08T13:58:00+09:00',
        ];
    }

    private static function endpoint(bool $withSecret): array
    {
        $e = [
            'id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc', 'object' => 'webhook_endpoint', 'url' => 'https://shop.example.com/webhooks/minapay',
            'description' => '本番の受注システム', 'enabled_events' => ['payment.confirmed', 'payment.overpaid', 'payment.expired'],
            'status' => 'enabled', 'disabled_reason' => null, 'failing_since' => null, 'previous_secret_expires_at' => null,
        ];
        if ($withSecret) {
            $e['secret'] = 'whsec_2b7f…（作成・再発行のときだけ）';
        }

        return $e + ['livemode' => true, 'created' => '2026-12-01T10:00:00+09:00', 'updated' => '2026-12-01T10:00:00+09:00'];
    }

    private static function delivery(): array
    {
        return [
            'id' => 'whd_8812', 'object' => 'webhook_delivery', 'event' => 'evt_6Tz1Hk8QwM2rBv4Nc9Xp3Ka', 'type' => 'payment.confirmed',
            'status' => 'succeeded', 'attempts' => 1, 'response_status' => 200, 'error' => null, 'duration_ms' => 182,
            'last_attempt_at' => '2026-12-08T14:14:03+09:00', 'next_attempt_at' => null, 'created' => '2026-12-08T14:14:02+09:00',
        ];
    }

    private static function event(string $host): array
    {
        return [
            'id' => 'evt_6Tz1Hk8QwM2rBv4Nc9Xp3Ka', 'object' => 'event', 'type' => 'payment.confirmed', 'api_version' => Events::API_VERSION,
            'created' => '2026-12-08T14:14:02+09:00', 'livemode' => true,
            'data' => ['object' => self::payment($host, 'confirmed')],
        ];
    }
}
