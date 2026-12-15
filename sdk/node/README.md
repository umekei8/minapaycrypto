# @minapay/minapay

みなペイ Crypto 加盟店API（v1）の Node.js クライアントです。Node.js 18 以上、依存ライブラリなし。TypeScript の型定義付き。

- API リファレンス：https://merchant.minapay-crypto.com/docs/api
- OpenAPI：https://merchant.minapay-crypto.com/docs/api/openapi.json

## 使い方

```js
import { MinaPay } from '@minapay/minapay';

const mp = new MinaPay(process.env.MINAPAY_SECRET_KEY);   // sk_test_… / sk_live_…

const payment = await mp.payments.create({
  amount_jpy: 5500,
  order_id: '10023',
  success_url: 'https://shop.example.com/thanks',
  cancel_url: 'https://shop.example.com/cart',
}, { idempotencyKey: 'order-10023' });
res.redirect(payment.checkout_url);
```

ステージング（テスト環境）では `new MinaPay(key, { baseUrl: 'https://staging.minapay-crypto.com/api' })`。

## Webhook の受信（Express）

```js
import express from 'express';
import { Webhook, MinaPaySignatureError } from '@minapay/minapay';

app.post('/minapay/webhook', express.raw({ type: 'application/json' }), (req, res) => {
  let event;
  try {
    // 署名は「受け取ったままの本文」で検証します（JSON に直してからでは一致しません）
    event = Webhook.constructEvent(req.body, req.get('MinaPay-Signature'), process.env.MINAPAY_WEBHOOK_SECRET);
  } catch (e) {
    return res.status(400).end();
  }
  if (event.type === 'payment.confirmed') {
    const payment = event.data.object;   // 注文 payment.order_id を支払い済みに
  }
  res.status(200).end();
});
```

## 主なメソッド

| 対象 | メソッド |
|---|---|
| 決済 | `payments.create / retrieve / update / cancel / all / each / qrSvg` |
| 返金記録 | `refunds.create(paymentId, …) / retrieve / update / cancel / all / each / forPayment` |
| 決済リンク | `paymentLinks.create / retrieve / deactivate / all / each` |
| 請求書 | `invoices.create / retrieve / update / delete / finalize / send / void / all / each` |
| Webhook 送信先 | `webhookEndpoints.create / retrieve / update / delete / rotateSecret / all / deliveries` |
| イベント | `events.retrieve / all / each / redeliver` |
| その他 | `rates() / quote(amountJpy) / summary(from, to, groupBy) / account() / testPayment(id, 'confirm')` |

- `each()` は `for await` でページをまたいで全件を返します。
- POST にはすべて Idempotency-Key を付けます（指定がなければ自動生成）。通信エラー・429・5xx は同じキーで最大2回まで再試行します。
- API のエラーは `MinaPayError`（`status`, `type`, `code`, `param`, `requestId`）、接続できないときは `MinaPayConnectionError` です。

## テスト

```bash
npm test
```
