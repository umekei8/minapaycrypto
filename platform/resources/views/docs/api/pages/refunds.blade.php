<div class="alert i">みなペイ Crypto はお客様の資金を預からない（ノンカストディ）ため、API で返金の<b>送金はできません</b>。加盟店がお客様へ返金したあと、その内容をここで記録します。記録すると決済の <code>refund_status</code> が更新されます。</div>

<h2>Refund オブジェクト</h2>
{{ $fields([
    ['id', 'string', 'RF- で始まる番号'],
    ['object', 'string', '"refund"'],
    ['payment', 'string', '対象の決済ID（pay_…）'],
    ['status', 'enum', 'pending（返金予定）/ succeeded（返金済み）/ canceled（記録を取消）'],
    ['amount_jpy', 'integer', '返金額（円）'],
    ['scope', 'enum', 'full（決済額以上）/ partial'],
    ['method', 'enum', 'crypto / cash / bank_transfer / other'],
    ['crypto', 'object|null', 'method が crypto のとき：currency, amount, to_address, tx_hash'],
    ['chain_verification', 'object|null', 'tx_hash を入れたとき：status（pending / matched / mismatch / not_found）, checked_at'],
    ['reason', 'enum', 'requested_by_customer / defective / overpayment / duplicate / late_payment / other'],
    ['memo', 'string|null', '社内メモ'],
    ['notify_customer', 'boolean', 'お客様への通知を希望したか'],
    ['customer_notified_at', 'datetime|null', 'お客様に通知した日時'],
    ['metadata', 'object', '自由項目'],
    ['created_by', 'enum', 'api / dashboard'],
    ['livemode', 'boolean', '本番なら true'],
    ['cancellation_reason', 'string|null', '取消の理由'],
    ['refunded_at', 'datetime|null', '返金した日（succeeded のとき）'],
    ['created / updated', 'datetime', '作成・更新日時'],
]) }}

<h2>返金を記録</h2>
{{ $ep('POST', '/v1/payments/{id}/refunds', '決済に返金記録を追加') }}
<p>送金を受け取った決済（confirmed / overpaid / underpaid / expired で受取数量があるもの）だけ記録できます。記録の合計が決済額を超えると <code>422 refund_exceeds_payment</code>。</p>
{{ $params([
    ['amount_jpy', 'integer', true, '返金額（円）。1〜10,000,000'],
    ['method', 'enum', true, 'crypto / cash / bank_transfer / other'],
    ['crypto.currency', 'enum', false, 'method が crypto のとき必須。BTC / ETH / SOL / XRP / JPYC'],
    ['crypto.amount', 'string', false, 'method が crypto のとき必須。送った数量'],
    ['crypto.to_address', 'string', false, '返金先アドレス（通貨の形式を確認します）'],
    ['crypto.tx_hash', 'string', false, '返金の TxHash。入れるとチェーン上の送金と照合し、refund.verified / refund.verification_failed で通知'],
    ['status', 'enum', false, 'pending / succeeded（既定 succeeded）'],
    ['reason', 'enum', false, '既定 requested_by_customer'],
    ['refunded_at', 'date', false, '返金した日（今日以前。succeeded で省略時は今日）'],
    ['memo', 'string', false, '2000文字以内'],
    ['notify_customer', 'boolean', false, 'お客様への通知を希望'],
    ['metadata', 'object', false, '自由項目'],
]) }}

<h2>返金記録の取得・一覧</h2>
{{ $ep('GET', '/v1/refunds/{id}', '1件取得') }}
{{ $ep('GET', '/v1/refunds', '一覧（payment・status・method で絞り込み、limit・starting_after）') }}
{{ $ep('GET', '/v1/payments/{id}/refunds', '決済ごとの一覧') }}

<h2>返金記録を更新</h2>
{{ $ep('POST', '/v1/refunds/{id}', 'status・amount_jpy・crypto・reason・memo・refunded_at・notify_customer・metadata を変更') }}
<p>返金方法（method）は変更できません。変える場合は記録を取り消して、記録し直してください。取り消した記録は変更できません（<code>refund_canceled</code>）。</p>

<h2>返金記録を取り消す</h2>
{{ $ep('POST', '/v1/refunds/{id}/cancel', '記録の取消（cancellation_reason 必須、255文字以内）') }}
