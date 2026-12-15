<h2>レート</h2>
{{ $ep('GET', '/v1/rates', '受け付けている通貨の現在の参考レート') }}
{{ $pre("{\n  \"object\": \"rate_set\",\n  \"base\": \"JPY\",\n  \"rates\": {\n    \"BTC\": { \"rate_jpy\": \"14552300.0000000000\", \"sources\": [\"…\", \"…\"] },\n    \"JPYC\": { \"rate_jpy\": \"1.0000000000\", \"sources\": [\"fixed\"] }\n  },\n  \"as_of\": \"2026-12-08T14:00:00+09:00\"\n}") }}
<p>複数の取引所の平均です（<code>sources</code> は使った取得元）。取得元の値が大きく食い違うときなど、レートを出せない通貨は <code>null</code> です。決済の適用レート（Payment の <code>rate_jpy</code>）は、通貨を選んだ時点のレートで決まり、この参考レートと異なる場合があります。</p>

<h2>見積もり</h2>
{{ $ep('GET', '/v1/quote', '決済を作らずに、利用料と通貨ごとの金額の目安を返す（amount_jpy 必須、platform_fee_payer 任意）') }}
<p>商品ページやカートで「BTC で約 0.0007」のように表示するときに使えます。実際の決済では送金を見分けるために末尾に数単位を足し、レートは通貨を選んだ時点で15分固定するため、金額は少し変わります。</p>

<h2>売上集計</h2>
{{ $ep('GET', '/v1/reports/summary', '期間の売上集計（from・to は YYYY-MM-DD、日本時間、最大366日。group_by = none / day / currency）') }}
{{ $pre("{\n  \"object\": \"report.summary\",\n  \"from\": \"2026-12-01\",\n  \"to\": \"2026-12-31\",\n  \"timezone\": \"Asia/Tokyo\",\n  \"totals\": { \"count\": 42, \"amount_jpy\": 315000, \"total_jpy\": 315000, \"platform_fee_jpy\": 3150, \"received\": { \"BTC\": \"0.0123\", \"XRP\": \"410.5\" } },\n  \"refunds\": { \"count\": 1, \"amount_jpy\": 5000 },\n  \"group_by\": \"day\",\n  \"groups\": [ { \"date\": \"2026-12-01\", \"count\": 3, … } ],\n  \"livemode\": true\n}") }}
<p>完了した決済（confirmed / overpaid）を完了日で集計します。<code>received</code> は通貨ごとの受取数量の合計です。<code>refunds</code> は期間中に登録した返金記録（取消を除く）です。</p>

<h2>イベント</h2>
{{ $ep('GET', '/v1/events', '直近30日のイベント（新しい順。type・limit・starting_after）') }}
{{ $ep('GET', '/v1/events/{id}', '1件取得') }}
<p>Webhook で送るのと同じ内容です。Webhook を受け取れなかったときの確認に使えます。イベントの種類は <a href="{{ route('docs.api', 'webhooks') }}">Webhook</a> を参照してください。</p>

<h2>アカウント</h2>
{{ $ep('GET', '/v1/account', '加盟店情報（読み取りのみ）') }}
{{ $fields([
    ['object', 'string', '"account"'],
    ['id', 'string', '加盟店コード'],
    ['store_name', 'string', '店舗名'],
    ['status', 'enum', 'active / suspended'],
    ['mode', 'enum', '決済モードの既定値（speed / normal / security）'],
    ['platform_fee_payer', 'enum', '利用料の負担者の既定値（merchant / customer）'],
    ['currencies', 'array', '今受け付けられる通貨（本番は受取ウォレット登録済みのもの）'],
    ['livemode', 'boolean', 'キーのモード'],
]) }}
