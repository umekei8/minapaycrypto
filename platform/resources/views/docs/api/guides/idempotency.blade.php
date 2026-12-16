<p>POST のリクエストには <code>Idempotency-Key</code> ヘッダー（255文字まで。注文番号や UUID など）を付けられます。通信が切れて結果がわからないときも、同じキーで送り直せば二重に作られません。</p>
<ul>
  <li>同じキー・同じ内容の再送には、24時間は最初の応答をそのまま返します（<code>Idempotent-Replayed: true</code>）</li>
  <li>同じキーで内容が違うと <code>409 idempotency_conflict</code></li>
  <li>最初のリクエストがまだ処理中なら <code>409 idempotency_key_in_use</code>（少し待って再試行）</li>
  <li>当社側のエラー（5xx）の結果は保存しないので、同じキーで再試行できます</li>
  <li>本番とテストのキーは別々に扱います</li>
</ul>
