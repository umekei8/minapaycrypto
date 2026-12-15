<p>みなペイ Crypto API は REST 形式の API です。自社サイト・業務システムから、暗号資産決済の作成・状態確認、返金の記録、決済リンク・請求書の発行、Webhook の設定などを行えます。</p>
<div class="card"><h3>基本情報</h3><dl class="kv">
  <dt>ベースURL</dt><dd><code>{{ $base }}</code></dd>
  <dt>形式</dt><dd>リクエスト：JSON（<code>Content-Type: application/json</code>）／レスポンス：JSON（UTF-8）</dd>
  <dt>認証</dt><dd>秘密キーを <code>Authorization: Bearer</code> で送ります（<a href="{{ route('docs.api', 'auth') }}">認証・共通仕様</a>）</dd>
  <dt>日時</dt><dd>ISO 8601（日本時間 +09:00 付き）</dd>
  <dt>金額</dt><dd>円は整数（<code>"amount_jpy": 5500</code>）、暗号資産の数量は精度を保つため<b>文字列</b>（<code>"0.00037811"</code>）</dd>
  <dt>ID</dt><dd><code>pay_</code> 決済、<code>RF-</code> 返金記録、<code>plink_</code> 決済リンク、<code>inv_</code> 請求書、<code>evt_</code> イベント、<code>we_</code> Webhook 送信先</dd>
  <dt>OpenAPI</dt><dd><a href="{{ route('docs.api.openapi') }}">openapi.json</a>（OpenAPI 3.1）。Postman・Insomnia への読み込みや、クライアントコードの自動生成に使えます</dd>
  <dt>SDK</dt><dd>PHP（<code>minapay/minapay-php</code>）・Node.js（<code>@minapay/minapay</code>）。決済の作成、ページ送り、Idempotency-Key の自動付与と再試行、Webhook 署名の検証に対応しています</dd>
  <dt>プラグイン</dt><dd>WooCommerce（WordPress）と EC-CUBE 4.2 / 4.3 用の決済プラグイン。設定画面にシークレットキーと Webhook 署名鍵を入れるだけで、注文が支払いの確定に合わせて「処理中」（EC-CUBE は「入金済み」）になります</dd>
</dl></div>
<h2>リソースと主なエンドポイント</h2>
{{ $table(['リソース', 'エンドポイント', '説明'], [
    ['決済 Payment', '/v1/payments', '決済の作成・取得・一覧・取消'],
    ['返金記録 Refund', '/v1/payments/{id}/refunds, /v1/refunds', '加盟店が行った返金の記録（送金はしません）'],
    ['決済リンク Payment Link', '/v1/payment_links', 'メールやSNSで送れる決済URL'],
    ['請求書 Invoice', '/v1/invoices', '請求書の作成・確定・送付・無効化'],
    ['レート Rate', '/v1/rates', '現在の参考レート'],
    ['イベント Event', '/v1/events', '状態変化の履歴（Webhook と同じ内容、直近30日）'],
    ['Webhook 送信先', '/v1/webhook_endpoints', '通知先 URL の登録・署名鍵の再発行'],
    ['アカウント', '/v1/account', '加盟店情報・受付通貨・決済モード（読み取りのみ）'],
], 0) }}
<div class="card"><h3>はじめての連携（最短手順）</h3><ol style="margin:0;padding-left:20px;line-height:2">
  <li>加盟店管理画面 › API・開発者 でテスト用の秘密キー（<code>sk_test_</code>）を発行</li>
  <li><code>POST /v1/payments</code> で決済を作成し、返ってきた <code>checkout_url</code> にお客様を移動</li>
  <li>Webhook <code>payment.confirmed</code> を受けて注文を確定（署名を必ず検証）</li>
  <li>テストモードで動作を確認し、本番キー（<code>sk_live_</code>）に切り替え</li>
</ol></div>
{{ $pre("curl {$base}/payments \\\n  -H \"Authorization: Bearer sk_test_…\" \\\n  -H \"Idempotency-Key: order-10023\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"amount_jpy\": 5500, \"description\": \"オリジナルTシャツ\", \"order_id\": \"10023\",\n       \"success_url\": \"https://shop.example.com/thanks\", \"cancel_url\": \"https://shop.example.com/cart\"}'") }}
<p class="hint">お客様が success_url に戻ってきたことは支払いの証明になりません。必ず Webhook か <code>GET /v1/payments/{id}</code> で状態を確認してください。</p>
