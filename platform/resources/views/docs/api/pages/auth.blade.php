<h2>APIキー</h2>
{{ $table(['接頭辞', '用途', '置き場所'], [
    ['sk_live_', '本番の秘密キー。すべての API 操作', 'サーバーのみ（公開禁止）'],
    ['sk_test_', 'テストモードの秘密キー（本番とデータが分かれます）', 'サーバーのみ（公開禁止）'],
]) }}
{{ $pre("curl {$base}/payments \\\n  -H \"Authorization: Bearer sk_test_…\"") }}
<p class="hint">キーは加盟店管理画面の「API・開発者」で発行します。キーの全体は発行時に一度だけ表示されます。再発行すると、旧キーも24時間は使えます（その間に切り替えてください）。キーがない・無効なときは <code>401 invalid_api_key</code> です。</p>

<h2>IPアドレス制限（任意）</h2>
<p>キーごとに、呼び出しを受け付けるIPアドレスを登録できます（「API・開発者」の各キーの「IPアドレス制限」）。1件ずつのアドレス（<code>203.0.113.10</code>）と範囲（<code>198.51.100.0/24</code>）が使え、IPv6 も可、最大20件です。登録すると、ほかの場所からの呼び出しは <code>403 ip_not_allowed</code> になります。空にすると制限なしです。キーを切り替えると、新しいキーにも同じ制限が引き継がれます。送信元のIPアドレスが固定でない環境（一部のレンタルサーバー・サーバーレスなど）では設定しないでください。</p>

<h2>冪等キー（二重作成の防止）</h2>
<p>POST・作成系のリクエストには <code>Idempotency-Key</code> ヘッダー（255文字以内。注文番号や UUID など）を付けられます。同じキーで同じ内容を再送すると、24時間は最初の結果をそのまま返します（レスポンスヘッダー <code>Idempotent-Replayed: true</code>）。同じキーで内容が異なる場合は <code>409 idempotency_conflict</code>。最初のリクエストがまだ処理中のあいだに同じキーで送ると <code>409 idempotency_key_in_use</code> です（少し待って再試行してください）。当社側のエラー（5xx）の結果は保存しないので、同じキーで再試行できます。本番とテストのキーは別々に扱います。</p>

<h2>ページング</h2>
<p>一覧は新しい順のカーソル方式です。<code>limit</code>（1〜100、既定 20）、<code>starting_after</code>（直前のページ最後のID）。決済の一覧だけ <code>ending_before</code> も使えます。</p>
{{ $pre("{\n  \"object\": \"list\",\n  \"data\": [ { \"id\": \"pay_8Hk2…\", … } ],\n  \"has_more\": true,\n  \"url\": \"/v1/payments\"\n}") }}

<h2>絞り込み</h2>
<p>決済の一覧は <code>status</code>・<code>currency</code>・<code>order_id</code>、作成日時の範囲 <code>created[gte]</code>・<code>created[lt]</code>（Unix 秒または ISO 8601）で絞り込めます。</p>

<h2>メタデータ</h2>
<p>決済・返金記録・決済リンク・請求書に <code>metadata</code>（キー最大50個・キー40文字以内、値500文字以内の文字列）を付けられます。自社の注文IDなどを入れておくと突合が楽になります。</p>

<h2>回数制限</h2>
<p>加盟店ごとに、本番キー 100 リクエスト／秒、テストキー 25 リクエスト／秒。超えると <code>429 rate_limited</code> です。少し待ってから再試行してください。各レスポンスに <code>X-RateLimit-Limit</code>（1秒あたりの上限）と <code>X-RateLimit-Remaining</code>（残り）を、429 には <code>Retry-After</code>（秒）を付けます。</p>

<h2>リクエストID</h2>
<p>すべてのレスポンスに <code>Request-Id</code> ヘッダー（<code>req_…</code>）を付けます。お問い合わせの際にお知らせください。加盟店管理画面の「API・開発者」でも直近のリクエスト（メソッド・パス・結果）を確認できます。リクエストの本文は保存しません。</p>

<h2>モード</h2>
<p>テストキーで作ったデータ（決済・リンク・請求書・返金記録・イベント・Webhook 送信先）は本番キーからは見えず、その逆も同じです。レスポンスの <code>livemode</code> で区別できます。</p>
