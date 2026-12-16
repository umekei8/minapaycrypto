<h3>回数制限</h3>
<p>加盟店ごとに、本番キーは毎秒100リクエスト、テストキーは毎秒25リクエストまでです。超えると <code>429 rate_limited</code>。各応答に <code>X-RateLimit-Limit</code>（1秒あたりの上限）と <code>X-RateLimit-Remaining</code>（残り）を、429 には <code>Retry-After</code>（秒）を付けます。SDK は 429 と 5xx を自動で再試行します。</p>
<h3>リクエスト ID</h3>
<p>すべての応答に <code>Request-Id</code> ヘッダー（<code>req_…</code>）を付けます。お問い合わせの際にお知らせください。加盟店管理画面の「API・開発者」でも、直近のリクエスト（メソッド・パス・結果）を確かめられます。リクエストの本文は保存しません。</p>
