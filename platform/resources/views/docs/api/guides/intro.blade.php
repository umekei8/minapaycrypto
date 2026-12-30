<p>みなペイ Crypto API は REST 形式の API です。自社のサイト・業務システムから、暗号資産（{{ implode('・', \App\Support\PaymentView::publicCoins()) }}）での支払いの作成と状態の確認、返金の記録、決済リンク・請求書の発行、Webhook の設定ができます。お客様の資金を当社が預かることはなく、代金は加盟店のウォレットに直接届きます。</p>
<ul class="facts">
  <li><b>ベース URL</b><span><code>{{ $base }}</code></span></li>
  <li><b>形式</b><span>HTTPS・JSON（UTF-8）。リクエストは <code>Content-Type: application/json</code></span></li>
  <li><b>日時</b><span>ISO 8601（日本時間 +09:00 付き）</span></li>
  <li><b>金額</b><span>円は整数（<code>5500</code>）、暗号資産の数量は精度を保つため<b>文字列</b>（<code>"0.00037811"</code>）</span></li>
  <li><b>ID</b><span><code>pay_</code> 決済・<code>RF-</code> 返金記録・<code>plink_</code> 決済リンク・<code>inv_</code> 請求書・<code>evt_</code> イベント・<code>we_</code> Webhook 送信先</span></li>
</ul>
<h3>はじめての連携</h3>
<ol class="steps">
  <li>加盟店管理画面「API・開発者」でテスト用のシークレットキー（<code>sk_test_</code>）を発行する</li>
  <li><a href="#payments.create">決済を作成</a>し、返ってきた <code>checkout_url</code> にお客様を案内する</li>
  <li>Webhook <code>payment.confirmed</code> を受けて注文を確定する（<a href="#webhooks">署名を必ず確かめる</a>）</li>
  <li><a href="#testing">テストモード</a>で動きを確かめ、本番キー（<code>sk_live_</code>）に切り替える</li>
</ol>
