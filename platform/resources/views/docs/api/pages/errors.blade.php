<p>エラーは HTTP ステータスと、共通の <code>error</code> オブジェクトで返します。<code>param</code> は原因のパラメータがわかるときだけ付きます。<code>message</code> は日本語の説明で、文言は変わることがあります。判定には <code>code</code> を使ってください。</p>
{{ $pre("HTTP/1.1 400 Bad Request\nRequest-Id: req_7Yc1…\n\n{\n  \"error\": {\n    \"type\": \"invalid_request_error\",\n    \"code\": \"invalid_amount\",\n    \"message\": \"金額は1円以上、10,000,000円以下で指定してください。\"\n  }\n}") }}
{{ $table(['HTTP', 'type', '意味'], [
    ['400', 'invalid_request_error', 'パラメータの誤り'],
    ['401', 'authentication_error', 'キーがない・無効'],
    ['403', 'permission_error', '加盟店が停止中・オンライン決済の契約がない'],
    ['404', 'invalid_request_error', '対象が存在しない（別のモードのデータを含む）'],
    ['409', 'idempotency_error', '冪等キーの競合'],
    ['422', 'payment_state_error', '今の状態ではできない操作（例：送金検知後の取消）'],
    ['429', 'rate_limit_error', '回数制限を超えた'],
    ['500 / 503', 'api_error', '当社側の障害・レート取得不可（冪等キー付きで再試行してください）'],
]) }}
<h2>主なエラーコード</h2>
{{ $table(['code', 'HTTP', '説明'], [
    ['invalid_api_key', '401', 'APIキーがない、または無効'],
    ['ip_not_allowed', '403', 'キーにIPアドレス制限があり、許可されていない場所から呼び出した'],
    ['merchant_suspended', '403', '加盟店が停止中'],
    ['online_not_enabled', '403', 'オンライン決済の契約がない（決済リンク・請求書）'],
    ['parameter_invalid', '400', 'パラメータの形式・値が正しくない（param に項目名）'],
    ['invalid_amount', '400', '金額が範囲外（1円〜10,000,000円）'],
    ['invalid_request', '400', '決済モード・利用料負担者・有効期限（300〜86400秒）の指定が正しくない'],
    ['currency_not_available', '400', '加盟店が受け付けていない通貨'],
    ['wallet_not_registered', '400', 'その通貨の受取ウォレットが未登録'],
    ['livemode_not_allowed', '400', 'テスト操作を本番キー・本番の決済に使った'],
    ['webhook_endpoint_limit', '400', 'Webhook 送信先の上限（本番・テストそれぞれ5件）'],
    ['resource_missing', '404', '指定したIDが見つからない'],
    ['idempotency_conflict', '409', '同じ Idempotency-Key で内容の違うリクエスト'],
    ['payment_not_cancelable', '422', '送金検知後の決済は取消不可'],
    ['invalid_state', '422', '今の状態ではできない操作（テスト操作など）'],
    ['payment_not_refundable', '422', '送金を受け取っていない決済への返金記録'],
    ['refund_exceeds_payment', '422', '返金記録の合計が決済額を超える'],
    ['refund_canceled', '422', '取り消した返金記録への操作'],
    ['invoice_not_draft', '422', '確定済みの請求書の変更・削除'],
    ['invoice_not_open', '422', '支払い待ちでない請求書の送付・無効化'],
    ['invoice_past_due', '422', '支払期限が過ぎた請求書の確定'],
    ['rate_limited', '429', '回数制限を超えた'],
    ['rate_unavailable', '503', '為替レートを取得できない（しばらくして再試行）'],
    ['too_many_open_payments', '503', '同じウォレットへの未完了の決済が多すぎる'],
]) }}
