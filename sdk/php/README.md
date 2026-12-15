# minapay-php

みなペイ Crypto 加盟店API（v1）の PHP クライアントです。PHP 8.1 以上、curl 拡張だけで動き、ほかのライブラリは不要です。

- API リファレンス：https://merchant.minapay-crypto.com/docs/api
- OpenAPI：https://merchant.minapay-crypto.com/docs/api/openapi.json

## 使い方

```php
use MinaPay\MinaPay;

$mp = new MinaPay(getenv('MINAPAY_SECRET_KEY'));   // sk_test_… / sk_live_…

// 決済を作って、お客様を決済ページへ
$payment = $mp->payments->create([
    'amount_jpy' => 5500,
    'order_id' => '10023',
    'success_url' => 'https://shop.example.com/thanks',
    'cancel_url' => 'https://shop.example.com/cart',
], ['idempotency_key' => 'order-10023']);   // 同じ注文で二重に作らない
header('Location: '.$payment['checkout_url']);
```

ステージング（テスト環境）では `new MinaPay($key, ['base_url' => 'https://staging.minapay-crypto.com/api'])`。

## Webhook の受信

```php
use MinaPay\SignatureException;
use MinaPay\Webhook;

try {
    $event = Webhook::constructEvent(file_get_contents('php://input'),
        $_SERVER['HTTP_MINAPAY_SIGNATURE'] ?? '', getenv('MINAPAY_WEBHOOK_SECRET'));
} catch (SignatureException) {
    http_response_code(400);
    exit;
}
if ($event['type'] === 'payment.confirmed') {
    $payment = $event['data']['object'];   // 注文 $payment['order_id'] を支払い済みに
}
http_response_code(200);
```

## 主なメソッド

| 対象 | メソッド |
|---|---|
| 決済 | `payments->create / retrieve / update / cancel / all / each / qrSvg` |
| 返金記録 | `refunds->create($paymentId, …) / retrieve / update / cancel / all / each / forPayment` |
| 決済リンク | `paymentLinks->create / retrieve / deactivate / all / each` |
| 請求書 | `invoices->create / retrieve / update / delete / finalize / send / void / all / each` |
| Webhook 送信先 | `webhookEndpoints->create / retrieve / update / delete / rotateSecret / all / deliveries` |
| イベント | `events->retrieve / all / each / redeliver` |
| その他 | `rates() / quote($amountJpy) / summary($from, $to, $groupBy) / account() / testPayment($id, 'confirm')` |

- 戻り値は API の JSON をそのまま配列にしたものです。
- `each()` はページをまたいで全件を順に返します。
- POST にはすべて Idempotency-Key を付けます（指定がなければ自動生成）。通信エラー・429・5xx は同じキーで最大2回まで再試行します。
- API のエラーは `MinaPay\ApiException`（`httpStatus`, `type`, `errorCode`, `param`, `requestId`）、接続できないときは `MinaPay\ConnectionException` です。

## テスト

```bash
composer install
composer test
```
