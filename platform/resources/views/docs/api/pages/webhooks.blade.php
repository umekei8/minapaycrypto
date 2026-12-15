<p>状態が変わると、登録した URL に <code>POST</code> で通知します。注文の確定・発送は <code>payment.confirmed</code>（または <code>payment.overpaid</code>）を受けてから行ってください。</p>
{{ $pre("POST https://shop.example.com/webhooks/minapay\nContent-Type: application/json\nMinaPay-Signature: t=1765170000,v1=5257a869…\nUser-Agent: MinaPay-Webhooks/1.0\n\n{\n  \"id\": \"evt_…\",\n  \"object\": \"event\",\n  \"type\": \"payment.confirmed\",\n  \"api_version\": \"2026-12-01\",\n  \"created\": \"2026-12-08T14:03:12+09:00\",\n  \"livemode\": true,\n  \"data\": { \"object\": { \"id\": \"pay_…\", \"object\": \"payment\", \"status\": \"confirmed\", … } }\n}") }}

<h2>イベントの種類</h2>
{{ $table(['type', '内容'], collect(\App\Models\WebhookEndpoint::EVENTS)->map(fn ($label, $type) => [$type, $label])->values()->all()) }}
<p class="hint"><code>data.object</code> は payment.* なら Payment、refund.* なら Refund、invoice.* なら Invoice オブジェクトです。</p>

<h2>署名の検証</h2>
<p><code>MinaPay-Signature</code> ヘッダーは <code>t=（Unix 秒）,v1=（署名）</code> の形です。署名は、<code>t</code> と受け取った本文（生のバイト列）を <code>.</code> でつないだ文字列の HMAC-SHA256（鍵は送信先の署名鍵 <code>whsec_…</code>）を16進で表したものです。署名鍵を再発行した直後の24時間は、新旧それぞれの鍵の <code>v1</code> が並びます。どれか1つが一致すれば正しい通知です。<code>t</code> が古すぎるもの（例：5分以上前）は捨てると、再送攻撃を防げます。</p>
{{ $pre("<"."?php\n\$body = file_get_contents('php://input');\n\$header = \$_SERVER['HTTP_MINAPAY_SIGNATURE'] ?? '';\n\$t = null; \$sigs = [];\nforeach (explode(',', \$header) as \$part) {\n    [\$k, \$v] = array_pad(explode('=', \$part, 2), 2, '');\n    if (\$k === 't') { \$t = \$v; } elseif (\$k === 'v1') { \$sigs[] = \$v; }\n}\n\$expected = hash_hmac('sha256', \$t.'.'.\$body, getenv('MINAPAY_WEBHOOK_SECRET'));\n\$ok = \$t !== null && abs(time() - (int) \$t) < 300\n    && array_filter(\$sigs, fn (\$s) => hash_equals(\$expected, \$s));\nif (! \$ok) { http_response_code(400); exit; }\n\$event = json_decode(\$body, true);\nhttp_response_code(200);") }}

<h2>応答と再送</h2>
<ul>
  <li>2xx を10秒以内に返してください。時間のかかる処理は、応答の後に行ってください。リダイレクトはたどりません。</li>
  <li>2xx 以外・タイムアウト・接続できないときは、1分後から間隔を広げて、最初の送信を含め最大16回（約3日間）送ります。</li>
  <li>5日間失敗が続いた送信先は自動で停止し、メールでお知らせします（<code>status: disabled</code>, <code>disabled_reason: failing</code>）。</li>
  <li>同じイベントが重複して届くことや、順番が前後することがあります。イベントの <code>id</code> で重複を除き、必要に応じて <code>GET /v1/payments/{id}</code> で最新の状態を確認してください。</li>
</ul>

<h2>送信先の管理</h2>
<p>送信先は管理画面の「API・開発者」か、次の API で管理します。https の公開URLだけ登録できます。本番・テストそれぞれ5件まで、キーと同じモードの送信先だけが対象です。</p>
{{ $fields([
    ['id', 'string', 'we_ で始まるID'],
    ['object', 'string', '"webhook_endpoint"'],
    ['url', 'string', '送信先URL'],
    ['description', 'string|null', '説明'],
    ['enabled_events', 'array', '受け取るイベント（["*"] はすべて）'],
    ['status', 'enum', 'enabled / disabled'],
    ['disabled_reason', 'enum|null', 'manual / failing'],
    ['failing_since', 'datetime|null', '失敗が続いている起点'],
    ['previous_secret_expires_at', 'datetime|null', '旧署名鍵が使える期限（再発行後24時間）'],
    ['secret', 'string', '署名鍵 whsec_…（作成・再発行のレスポンスにだけ含まれます）'],
    ['livemode / created / updated', '', 'モード・作成・更新日時'],
]) }}
{{ $ep('POST', '/v1/webhook_endpoints', '作成（url・enabled_events 必須、description 任意）') }}
{{ $ep('GET', '/v1/webhook_endpoints', '一覧') }}
{{ $ep('GET', '/v1/webhook_endpoints/{id}', '1件取得') }}
{{ $ep('POST', '/v1/webhook_endpoints/{id}', '変更（url・description・enabled_events、disabled: true で停止 / false で再開）') }}
{{ $ep('POST', '/v1/webhook_endpoints/{id}/rotate_secret', '署名鍵の再発行（旧鍵も24時間有効）') }}
{{ $ep('DELETE', '/v1/webhook_endpoints/{id}', '削除') }}

<h2>送信履歴と再送</h2>
{{ $ep('GET', '/v1/webhook_endpoints/{id}/deliveries', '送信履歴（新しい順。limit 1〜100、status = pending / succeeded / failed）') }}
<p>1件ごとに <code>event</code>・<code>type</code>・<code>status</code>・<code>attempts</code>（試行回数）・<code>response_status</code>（相手のHTTPステータス）・<code>error</code>・<code>duration_ms</code>・<code>last_attempt_at</code>・<code>next_attempt_at</code>（再送予定）を返します。送った本文・相手の応答本文は保存しません。</p>
{{ $ep('POST', '/v1/events/{id}/redeliver', 'イベントを今すぐ再送（{"endpoint": "we_…"} で送信先を1つに絞れます）') }}
<p>そのイベントを送った送信先に、すぐにもう一度送ります。結果は送信履歴と同じ形で返します。受信側の不具合を直した後の確認に使えます。</p>
