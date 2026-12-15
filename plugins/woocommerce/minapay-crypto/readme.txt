=== みなペイ Crypto for WooCommerce ===
Contributors: ganecci
Tags: crypto, bitcoin, jpyc, payment gateway, japan
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 9.5
Stable tag: 1.0.0
License: GPLv2 or later

暗号資産（BTC / ETH / SOL / XRP / JPYC）で円建ての支払いを受け付けます。

== Description ==

お客様はチェックアウトで「暗号資産で支払う（みなペイ Crypto）」を選び、みなペイ Crypto の決済ページで通貨を選んで送金します。
支払いが確定すると、注文は自動で「処理中」になります（署名付き Webhook、およびお客様がショップに戻った時点の確認）。

* 日本円（JPY）のストアで使えます。
* ブロック形式のチェックアウト・従来のチェックアウトの両方に対応。
* 送金検知で「保留中」、確定で「処理中」、期限切れで「失敗」になり、注文メモに通貨・数量・TxID を残します。
* 返金は加盟店管理画面の「返金記録」で行ってください（このプラグインからは返金しません）。

== Installation ==

1. プラグインをアップロードして有効化します。
2. WooCommerce → 設定 → 決済 → みなペイ Crypto を開きます。
3. 加盟店管理画面「API・開発者」で発行したシークレットキー（sk_live_… / テストは sk_test_…）を入力して保存します。接続できると店舗名と受付通貨が表示されます。
4. 加盟店管理画面で Webhook 送信先を追加します。URL は設定画面に表示される https://（ショップ）/?wc-api=wc_gateway_minapay 、イベントは「すべて」。表示された署名鍵 whsec_… をプラグインの「Webhook 署名鍵」に入力します。
5. テストキーで注文し、決済ページのテスト操作「送金して確定」で注文が「処理中」になることを確認してから、本番キーに切り替えます。
