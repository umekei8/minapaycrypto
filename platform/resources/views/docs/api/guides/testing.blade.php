<p>テストキー（<code>sk_test_</code>）で作ったデータは本番と完全に分かれ、実際の送金・メール送付は行いません。テストの決済も本番と同じ順に状態が変わり、Webhook も（テスト用の送信先に）届きます。レスポンスの <code>livemode</code> で区別できます。</p>
<ul>
  <li>チェーン上の動きは <a href="#test.payments">テスト操作</a> で再現できます。テストの決済ページにも同じボタンが出ます</li>
  <li>返金記録の <code>crypto.tx_hash</code> を <code>test_ok_…</code> で始めると照合が一致（<code>refund.verified</code>）、<code>test_ng_…</code> で始めると不一致（<code>refund.verification_failed</code>）になります</li>
</ul>
<h3>本番への切り替え</h3>
<ol class="steps">
  <li>本番の受取ウォレットを登録する</li>
  <li>本番キー（<code>sk_live_</code>）を発行し、サーバーの設定を差し替える</li>
  <li>本番用の Webhook 送信先を登録し、署名鍵を設定する</li>
</ol>
