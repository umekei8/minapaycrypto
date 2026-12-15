# みなペイ Crypto for WooCommerce

WordPress / WooCommerce 用の決済プラグインです。導入手順は [minapay-crypto/readme.txt](minapay-crypto/readme.txt) を見てください。

## 確認済みの環境

WordPress 6.7.1、WooCommerce 9.5.1（ブロック形式のチェックアウト）、PHP 8.3 で次を確認しました。

- チェックアウトに「暗号資産で支払う（みなペイ Crypto）」が表示され、注文すると決済ページへ移る
- 決済ページで支払うとショップのサンクスページに戻り、注文が「処理中」になる（Webhook が届く前でも）
- 署名付き Webhook（payment.confirmed）で注文が「処理中」になる。署名が違うと 400、同じ通知の重複は1回だけ反映
- 同じ注文で二重に決済を作らない（同じ決済ページを返す）

## 配布用 ZIP

```bash
cd plugins/woocommerce && zip -r minapay-crypto.zip minapay-crypto
```
