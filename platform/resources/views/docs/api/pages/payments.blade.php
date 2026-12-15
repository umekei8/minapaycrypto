<h2>Payment オブジェクト</h2>
{{ $fields([
    ['id', 'string', 'pay_ で始まるID'],
    ['object', 'string', '"payment"'],
    ['status', 'enum', '下の「状態」参照'],
    ['amount_jpy', 'integer', '商品代金（円）'],
    ['total_jpy', 'integer', 'お客様の支払額（円）。利用料をお客様が負担する場合は amount_jpy + platform_fee.amount_jpy'],
    ['currency', 'string|null', 'BTC / ETH / SOL / XRP / JPYC。お客様が選ぶまでは null'],
    ['crypto_amount', 'string|null', '請求数量（識別用の端数を含む）'],
    ['rate_jpy', 'string|null', '適用レート（1単位あたり円）'],
    ['network', 'string|null', 'bitcoin / ethereum / solana / xrpl'],
    ['pay_to', 'object|null', 'address、XRP は destination_tag、SOL は reference'],
    ['payment_uri', 'string|null', 'ウォレット用の URI（QRコードの中身）。テストモードでは null'],
    ['received_amount', 'string|null', '受け取った数量の合計'],
    ['confirmations', 'object', 'current / required（必要数は決済モードと通貨で決まる）'],
    ['mode', 'enum', 'speed / normal / security'],
    ['platform_fee', 'object', 'payer（merchant / customer）、amount_jpy（お客様負担の場合の利用料・税込。加盟店負担なら 0）'],
    ['refund_status', 'enum', 'none / pending / partial / full（返金記録から計算）'],
    ['description', 'string|null', 'お客様に表示する内容'],
    ['order_id', 'string|null', '加盟店側の注文番号'],
    ['expires_at', 'datetime', '支払期限'],
    ['rate_locked_until', 'datetime|null', 'レートの固定期限（通貨選択から15分）'],
    ['detected_at / confirmed_at', 'datetime|null', '送金検知・確定の日時'],
    ['metadata', 'object', '自由項目'],
    ['livemode', 'boolean', '本番なら true'],
    ['created', 'datetime', '作成日時'],
    ['transactions', 'array', 'tx_hash, amount, from, confirmations, detected_at（一覧では省略）'],
    ['channel', 'string', '作成元：api / link / invoice / tag / terminal'],
    ['checkout_url', 'string|null', '決済ページのURL（端末決済では null）'],
    ['customer_email', 'string|null', '支払い完了メールの送付先'],
    ['success_url / cancel_url', 'string|null', '決済後の戻り先'],
]) }}

<h2>状態（status）</h2>
{{ $table(['値', '意味'], [
    ['requires_currency', '作成直後。お客様の通貨選択待ち'],
    ['awaiting_payment', '通貨選択済み。送金待ち（レート固定中）'],
    ['detected', '送金を検知（受付済み）。承認待ち'],
    ['confirmed', '必要な承認数に到達＝確定（取消不可。返金は返金記録で対応）'],
    ['underpaid', '不足入金（期限内なら不足分の追加送金を待つ）'],
    ['overpaid', '過剰入金で確定（差額は返金記録で対応）'],
    ['expired', '期限切れ'],
    ['canceled', '送金前に取消'],
    ['failed', 'チェーン上で無効になった'],
]) }}
<p class="hint">商品の確定・発送は <code>confirmed</code>（または <code>overpaid</code>）になってから行ってください。必要な承認数が 0 の通貨・決済モード（例：speed）では、送金の検知で確定になります。</p>

<h2>決済を作成</h2>
{{ $ep('POST', '/v1/payments', '決済を作成し、決済ページ（checkout_url）を発行') }}
{{ $params([
    ['amount_jpy', 'integer', true, '金額（円）。1〜10,000,000'],
    ['currency', 'string', false, '通貨を指定すると、作成と同時に数量・レートを固定（awaiting_payment）。省略するとお客様が決済ページで選びます'],
    ['description', 'string', false, 'お客様に表示する内容（255文字以内）'],
    ['order_id', 'string', false, '加盟店側の注文番号（64文字以内）'],
    ['customer_email', 'string', false, '支払い完了メールの送付先'],
    ['success_url / cancel_url', 'string', false, '決済後・取消時の戻り先（http / https）。決済が完了すると支払い画面は3秒後に自動で success_url に戻ります。その際 payment_id・status・order_id をクエリに付けます'],
    ['expires_in', 'integer', false, '支払期限（秒）。300〜86400、既定 3600。通貨選択後はレート固定の15分が期限'],
    ['mode', 'enum', false, 'speed / normal / security（省略時は加盟店の設定）'],
    ['platform_fee_payer', 'enum', false, 'merchant / customer（省略時は加盟店の設定）'],
    ['metadata', 'object', false, '自由項目'],
]) }}
{{ $pre("{\n  \"id\": \"pay_3fQ9…\",\n  \"object\": \"payment\",\n  \"status\": \"requires_currency\",\n  \"amount_jpy\": 5500,\n  \"total_jpy\": 5500,\n  \"currency\": null,\n  \"crypto_amount\": null,\n  \"platform_fee\": { \"payer\": \"merchant\", \"amount_jpy\": 0 },\n  \"order_id\": \"10023\",\n  \"expires_at\": \"2026-12-08T15:00:00+09:00\",\n  \"livemode\": false,\n  \"channel\": \"api\",\n  \"checkout_url\": \"https://…/pay/pay_3fQ9…\",\n  …\n}") }}

<h2>決済を取得</h2>
{{ $ep('GET', '/v1/payments/{id}', '1件取得（transactions を含む）') }}
<p>送金待ち・承認待ちの決済は、取得のときにもチェーンの状態を確認してから返します。</p>

<h2>決済の一覧</h2>
{{ $ep('GET', '/v1/payments', '新しい順') }}
{{ $params([
    ['limit', 'integer', false, '1〜100、既定 20'],
    ['starting_after / ending_before', 'string', false, '決済ID（カーソル）'],
    ['status', 'enum', false, '状態で絞り込み'],
    ['currency', 'string', false, '通貨で絞り込み'],
    ['order_id', 'string', false, '注文番号で絞り込み'],
    ['created[gte] / created[lt]', 'string', false, '作成日時の範囲（Unix 秒または ISO 8601）'],
]) }}

<h2>決済を取り消す</h2>
{{ $ep('POST', '/v1/payments/{id}/cancel', '送金の検知前だけ取り消せます') }}
<p>送金を検知した後は <code>422 payment_not_cancelable</code>。返金が必要な場合は、お客様へ返金してから<a href="{{ route('docs.api', 'refunds') }}">返金記録</a>を登録してください。</p>

<h2>決済を変更する</h2>
{{ $ep('POST', '/v1/payments/{id}', '説明・メタデータの変更、通貨の選択') }}
{{ $params([
    ['currency', 'string', false, '通貨を選んでいない決済（requires_currency）だけ。選ぶと金額・送金先が決まり、15分のレート固定が始まります。選んだ後は 422'],
    ['description', 'string|null', false, '255文字以内'],
    ['metadata', 'object', false, '既存の metadata に上書きでまとめます。値を null または "" にしたキーは削除。合計50件まで'],
]) }}
<p>どれも指定しないと <code>400 parameter_missing</code>。<code>Idempotency-Key</code> に対応します。</p>

<h2>決済のQRコード</h2>
{{ $ep('GET', '/v1/payments/{id}/qr', 'payment_uri のQRコードを SVG で返す（size 120〜1024、margin 0〜8）') }}
<p>自社の決済画面にQRコードを出すときに使えます。通貨を選ぶ前や、テストモードの決済（送金先がない）では <code>409</code>。レスポンスは <code>image/svg+xml</code> です。</p>
