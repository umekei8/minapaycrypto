{
const {tbl, card, def} = MP;
const X = [['API','x-overview']], D = '決定', Q = '要確認';
def('x-overview', 'api', 'API 概要・認証', X, () => `<p>みなペイ Crypto の REST API で、自社サイトやシステムから決済を作成・確認できます。</p>
  ${card('基本', `<dl class="kv"><dt>ベースURL</dt><dd><code>https://api.minapay-crypto.com/v1</code></dd><dt>形式</dt><dd>JSON（UTF-8）</dd><dt>認証</dt><dd><code>Authorization: Bearer sk_live_…</code>（秘密キー）</dd><dt>テスト</dt><dd><code>sk_test_…</code> を使うとテストモード（実際の送金なし）</dd><dt>キーの取得</dt><dd>加盟店管理画面 › <a href="#m-api">API・開発者</a></dd><dt>二重作成の防止</dt><dd><code>Idempotency-Key</code> ヘッダー</dd><dt>回数制限</dt><dd>100リクエスト／分（超過時 429）</dd></dl>`)}
  ${tbl(['メソッド','パス','用途'], [['POST','/v1/payments','決済を作成し、決済ページURLを受け取る'],['GET','/v1/payments/{id}','決済の状態を取得'],['GET','/v1/payments','決済の一覧（期間・状態で絞り込み）'],['POST','/v1/payments/{id}/cancel','未入金の決済を取り消す'],['POST','/v1/payment_links','メールリンクを作成'],['POST','/v1/invoices','請求書を作成'],['GET','/v1/rates','現在のレート']], {nofilter:true})}`, [[D,'API の設計は Stripe の形（Bearer 認証・公開/秘密キー・テストキー・Webhook 署名）に合わせます。']]);
def('x-payments', 'api', '決済API', [...X, ['決済API','x-payments']], () => `<h2>決済を作成</h2><pre>curl https://api.minapay-crypto.com/v1/payments \\
  -H "Authorization: Bearer sk_test_xxx" \\
  -H "Idempotency-Key: order-10023" \\
  -d amount_jpy=5500 \\
  -d description="オリジナルTシャツ" \\
  -d order_id=10023 \\
  -d success_url=https://shop.example.com/thanks</pre>
  <h3>レスポンス</h3><pre>{
  "id": "pay_8Hk2…",
  "status": "waiting_payment",
  "amount_jpy": 5500,
  "platform_fee_payer": "merchant",
  "checkout_url": "https://pay.minapay-crypto.com/c/pay_8Hk2…",
  "expires_at": "2026-12-06T12:15:00+09:00",
  "livemode": false
}</pre>
  <h3>確定後に取得できる項目（抜粋）</h3><pre>{
  "status": "confirmed",
  "crypto": { "currency": "BTC", "amount": "0.00037811", "network": "bitcoin" },
  "rate_jpy": "14552300",
  "tx_id": "9f3c…a81e",
  "confirmations": 6
}</pre>
  <h2>状態（status）</h2>${tbl(['値','意味'], [['waiting_payment','送金待ち'],['detected','送金を検知（受付済み）。承認待ち'],['confirmed','モードで決めた承認数に到達＝確定'],['underpaid','不足入金'],['expired','期限切れ'],['canceled','取り消し']], {nofilter:true})}`, [[Q,'決済ごとに決済モード（speed / normal / security）を API で指定できるようにするか。']]);
def('x-webhooks', 'api', 'Webhook', [...X, ['Webhook','x-webhooks']], () => `<p>決済の状態が変わると、登録した URL に POST で通知します。</p>${tbl(['イベント','タイミング'], [['payment.detected','送金を検知した（未確定）'],['payment.confirmed','確定した（商品の発送はこれを待つことを推奨）'],['payment.underpaid','不足入金'],['payment.expired','期限切れ'],['payment.alert','承認遅延などのアラート']], {nofilter:true})}
  <h3>署名の検証</h3><pre>MinaPay-Signature: t=1733456789,v1=5257a869e7ecebeda32a…
// v1 = HMAC-SHA256( webhook_secret, t + "." + 生のリクエストボディ )</pre><p class="hint">2xx 以外が返ると、最大24時間、間隔を空けて再送します。</p>`, []);
def('x-sandbox', 'api', 'テストモード', [...X, ['テストモード','x-sandbox']], () => `<p>テストキー（<code>sk_test_</code>）で作った決済は、実際のブロックチェーンを使いません。決済ページに「テスト」表示が出て、ボタンで各状態を再現できます。</p>${tbl(['テスト用の操作','結果'], [['「送金を検知」ボタン','payment.detected を送信'],['「確定」ボタン','payment.confirmed を送信'],['「不足入金」ボタン','payment.underpaid を送信'],['放置','期限で payment.expired']], {nofilter:true})}`, [[D,'別のテスト用アカウントは作らず、同じアカウントのテストキーで完結させます。']]);
def('x-terminal', 'api', '端末API（内部）', [...X, ['端末API','x-terminal']], () => `<p>Android 端末アプリとサーバーの連携用です（加盟店には公開しません）。</p>${tbl(['メソッド','パス','用途'], [['POST','/terminal/v1/login','加盟店コード＋パスワード'],['POST','/terminal/v1/activate','アクティベートキーで端末を有効化。端末トークンを発行'],['GET','/terminal/v1/config','店舗名・受取ウォレット・決済モード・使える通貨'],['GET','/terminal/v1/rates','サーバーの平均レート'],['POST','/terminal/v1/payments','決済を作成（端数・宛先タグ・reference はサーバーで割当）'],['GET','/terminal/v1/payments/{id}','状態（承認数）を取得'],['GET','/terminal/v1/payments','取引履歴'],['POST','/terminal/v1/heartbeat','端末の稼働状況（最終通信）']], {nofilter:true})}`,
  [[D,'決済の作成と監視をサーバー側に移し、端末は表示と印刷に専念します。端末の電源が切れても承認待ちの追跡が続きます。'],[Q,'端末が通信できないときは決済不可とする案です。よいか。']]);
}
