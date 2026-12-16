<div class="cards">
  <div class="cardx"><b>PHP</b><code>composer require minapay/minapay-php</code><span>PHP 8.1 以上。curl 拡張だけで動きます</span></div>
  <div class="cardx"><b>Node.js</b><code>npm install @minapay/minapay</code><span>Node 18 以上。TypeScript の型付き</span></div>
  <div class="cardx"><b>OpenAPI</b><a href="{{ route('docs.api.openapi') }}"><code>openapi.json</code></a><span>OpenAPI 3.1。Postman・Insomnia への読み込みやコード生成に</span></div>
</div>
<p class="muted">Packagist・npm への公開は準備中です。公開までは GitHub の <code>sdk/php</code>・<code>sdk/node</code> から導入できます。</p>
<p>SDK は Idempotency-Key の自動付与と再試行、ページ送り（<code>each()</code>）、Webhook 署名の確認に対応しています。</p>
<h3>プラグイン</h3>
<p>WooCommerce（WordPress）と EC-CUBE 4.2 / 4.3 用の決済プラグインがあります。設定画面にシークレットキーと Webhook 署名鍵を入れるだけで、支払いの確定に合わせて注文が「処理中」（EC-CUBE は「入金済み」）になります。</p>
