<p>エラーは HTTP ステータスと、共通の <code>error</code> オブジェクトで返します。<code>param</code> は原因のパラメーターがわかるときだけ付きます。<code>message</code> は日本語の説明で、文言は変わることがあります。判定には <code>code</code> を使ってください。</p>
<table class="tbl">
  <thead><tr><th>HTTP</th><th>type</th><th>意味</th></tr></thead>
  <tbody>
  @foreach ([
    ['400', 'invalid_request_error', 'パラメーターの誤り'],
    ['401', 'authentication_error', 'キーがない・無効'],
    ['403', 'permission_error', '加盟店が停止中・オンライン決済の契約がない・初期費用が未入金・IP 制限'],
    ['404', 'invalid_request_error', '対象が存在しない（別のモードのデータを含む）'],
    ['405', 'invalid_request_error', 'その URL で使えないメソッド'],
    ['409', 'idempotency_error', '冪等キーの競合・同じキーのリクエストを処理中'],
    ['422', 'payment_state_error', '今の状態ではできない操作'],
    ['429', 'rate_limit_error', '回数制限を超えた'],
    ['500・503', 'api_error', '当社側の障害・レートを取得できない（冪等キー付きで再試行）'],
  ] as [$h, $t, $d])
    <tr><td><span class="st s{{ $h[0] }}">{{ $h }}</span></td><td><code>{{ $t }}</code></td><td>{{ $d }}</td></tr>
  @endforeach
  </tbody>
</table>
<h3>主なエラーコード</h3>
<table class="tbl codes">
  <thead><tr><th>code</th><th>HTTP</th><th>説明</th></tr></thead>
  <tbody>
  @foreach ([
    ['invalid_api_key', '401', 'API キーがない、または無効'],
    ['ip_not_allowed', '403', '許可されていない IP アドレスからの呼び出し'],
    ['merchant_suspended', '403', '加盟店が停止中'],
    ['online_not_enabled', '403', 'オンライン決済の契約がない（本番での決済リンク・請求書・Webhook 送信先の作成）'],
    ['initial_fee_unpaid', '403', '「オンラインのみ」プランのオンライン初期費用が未入金（本番での決済・決済リンク・請求書の確定・Webhook 送信先の作成）。テストキーは使えます。入金の確認後に本番を使えます'],
    ['parameter_missing', '400', '必要なパラメーターがない'],
    ['parameter_invalid', '400', 'パラメーターの形式・値が正しくない（param に項目名）'],
    ['invalid_amount', '400', '金額が範囲外（1円〜10,000,000円）'],
    ['invalid_request', '400', '決済モード・利用料負担者・有効期限の指定が正しくない'],
    ['currency_not_available', '400', '加盟店が受け付けていない通貨'],
    ['wallet_not_registered', '400', 'その通貨の受取ウォレットが未登録'],
    ['livemode_not_allowed', '400', 'テスト操作を本番キー・本番の決済に使った'],
    ['webhook_endpoint_limit', '400', 'Webhook 送信先の上限（本番・テストそれぞれ5件）'],
    ['resource_missing', '404', '指定した ID・URL が見つからない'],
    ['method_not_allowed', '405', 'その URL で使えないメソッド'],
    ['idempotency_conflict', '409', '同じ Idempotency-Key で内容の違うリクエスト'],
    ['idempotency_key_in_use', '409', '同じ Idempotency-Key の最初のリクエストがまだ処理中'],
    ['payment_not_cancelable', '422', '送金を検知した決済は取り消せない'],
    ['invalid_state', '422', '今の状態ではできない操作（送信先のないイベントの再送など）'],
    ['payment_unexpected_state', '422', '通貨を選ぶ前・テストモードの決済のQRコード'],
    ['payment_not_refundable', '422', '送金を受け取っていない決済への返金記録'],
    ['refund_exceeds_payment', '422', '返金記録の合計が決済額を超える'],
    ['refund_canceled', '422', '取り消した返金記録への操作'],
    ['invoice_not_draft', '422', '確定した請求書の変更・削除'],
    ['invoice_not_open', '422', '支払い待ちでない請求書の送付・無効化'],
    ['invoice_past_due', '422', '支払期限を過ぎた請求書の確定'],
    ['rate_limited', '429', '回数制限を超えた'],
    ['internal_error', '500', '当社側の予期しないエラー（同じ Idempotency-Key で再試行できます）'],
    ['rate_unavailable', '503', '為替レートを取得できない'],
    ['maintenance', '503', 'メンテナンス中（Retry-After の秒数を目安に再試行）'],
    ['service_unavailable', '503', '一時的に利用できない'],
    ['too_many_open_payments', '503', '同じウォレットへの未完了の決済が多すぎる'],
  ] as [$c, $h, $d])
    <tr id="error-{{ $c }}"><td><code>{{ $c }}</code></td><td><span class="st s{{ $h[0] }}">{{ $h }}</span></td><td>{{ $d }}</td></tr>
  @endforeach
  </tbody>
</table>
