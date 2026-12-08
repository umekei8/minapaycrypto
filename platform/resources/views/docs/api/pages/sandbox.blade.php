<p>テストキー（<code>sk_test_</code>）で作ったデータは本番と完全に分かれ、実際の送金・メール送付は行いません。テストの決済は本番と同じ状態遷移で動き、Webhook も（テスト用の送信先に）届きます。</p>
<h2>テスト操作</h2>
<p>チェーン上の動きを、次の API で再現できます（テストキー・テストの決済だけ）。テストの決済ページにも同じ操作のボタンが出ます。</p>
{{ $ep('POST', '/v1/test/payments/{id}/{action}', 'action：detect / confirm / expire / delay') }}
{{ $table(['action', '動き'], [
    ['detect', '送金が届く。本文の amount（数量の文字列）で数量を指定でき、足りなければ underpaid、多ければ overpaid。省略時は不足分ちょうど'],
    ['confirm', '必要な承認数に到達（未検知なら全額の送金を検知してから）'],
    ['expire', '今すぐ期限切れにする'],
    ['delay', '承認の遅延を通知（payment.confirmation_delayed）。検知済み（detected）の決済だけ。決済は detected のまま'],
]) }}
{{ $pre("curl -X POST {$base}/test/payments/pay_3fQ9…/detect \\\n  -H \"Authorization: Bearer sk_test_…\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"amount\": \"0.0001\"}'") }}
<p>本番キーで呼ぶと <code>400 livemode_not_allowed</code>、その状態でできない操作は <code>422 invalid_state</code> です。</p>
<h2>返金記録の照合</h2>
<p>テストの返金記録では、<code>crypto.tx_hash</code> を <code>test_ok_…</code> で始めると照合が一致（<code>refund.verified</code>）、<code>test_ng_…</code> で始めると不一致（<code>refund.verification_failed</code>）になります。</p>
<h2>本番への切り替え</h2>
<ol style="padding-left:20px">
  <li>本番の受取ウォレットを登録する</li>
  <li>本番キー（<code>sk_live_</code>）を発行し、サーバーの設定を差し替える</li>
  <li>本番用の Webhook 送信先を登録し、署名鍵を設定する</li>
</ol>
