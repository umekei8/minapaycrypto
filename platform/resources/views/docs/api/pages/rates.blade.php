<h2>レート</h2>
{{ $ep('GET', '/v1/rates', '受け付けている通貨の現在の参考レート') }}
{{ $pre("{\n  \"object\": \"rate_set\",\n  \"base\": \"JPY\",\n  \"rates\": {\n    \"BTC\": { \"rate_jpy\": \"14552300.0000000000\", \"sources\": [\"…\", \"…\"] },\n    \"JPYC\": { \"rate_jpy\": \"1.0000000000\", \"sources\": [\"fixed\"] }\n  },\n  \"as_of\": \"2026-12-08T14:00:00+09:00\"\n}") }}
<p>複数の取引所の平均です（<code>sources</code> は使った取得元）。取得元の値が大きく食い違うときなど、レートを出せない通貨は <code>null</code> です。決済の適用レート（Payment の <code>rate_jpy</code>）は、通貨を選んだ時点のレートで決まり、この参考レートと異なる場合があります。</p>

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
