<p>管理画面の「メールリンク決済」「請求書決済」と同じものを API で作れます。オンライン決済の契約と、受付通貨の受取ウォレットが必要です（テストキーでは不要）。</p>

<h2>決済リンク Payment Link</h2>
{{ $fields([
    ['id', 'string', 'plink_ で始まるID'],
    ['object', 'string', '"payment_link"'],
    ['number', 'string', '管理画面の番号'],
    ['url', 'string', 'お客様に送るURL'],
    ['status', 'enum', 'active / paying（決済中）/ completed / expired / deactivated'],
    ['amount_jpy', 'integer', '金額（円）'],
    ['description', 'string', '内容（お客様に表示）'],
    ['reusable', 'boolean', 'true なら何度でも支払える'],
    ['completed_count', 'integer', '完了した支払いの数'],
    ['customer_email', 'string|null', '送付先'],
    ['customer_name', 'string|null', 'メールの宛名（例：山田 太郎）'],
    ['honorific', 'string|null', '敬称（様 / 御中）'],
    ['message', 'string|null', 'メッセージ'],
    ['metadata', 'object', '自由項目'],
    ['expires_at / sent_at', 'datetime|null', '有効期限・メール送付日時'],
    ['livemode / created', '', '本番かどうか・作成日時'],
]) }}
{{ $ep('POST', '/v1/payment_links', '決済リンクを作成') }}
{{ $params([
    ['amount_jpy', 'integer', true, '1〜10,000,000'],
    ['description', 'string', true, '100文字以内'],
    ['reusable', 'boolean', false, '既定 false（1回限り）'],
    ['expires_at', 'datetime', false, '有効期限（未来、作成から30日以内）。既定は7日後'],
    ['customer_email', 'string', false, '指定すると本番ではリンクをメールで送付'],
    ['customer_name', 'string', false, 'メールの宛名（100文字まで）。省略すると「お客様」'],
    ['honorific', 'string', false, '様 / 御中（省略時は 様）'],
    ['message', 'string', false, 'メールに添えるメッセージ（1000文字以内）'],
    ['metadata', 'object', false, '自由項目'],
]) }}
{{ $ep('GET', '/v1/payment_links', '一覧（limit・starting_after）') }}
{{ $ep('GET', '/v1/payment_links/{id}', '1件取得（このリンクからの決済 payments を含む）') }}
{{ $ep('POST', '/v1/payment_links/{id}/deactivate', '無効化') }}

<h2>請求書 Invoice</h2>
<p>下書き（draft）→ 確定（open。番号と支払いページが付く）→ 支払い済み（paid）／無効（void）の順に進みます。印刷・PDF保存は <code>hosted_invoice_url</code> のページから行えます。テストキーでは番号が TEST- で始まり、メールは送りません。</p>
{{ $fields([
    ['id', 'string', 'inv_ で始まるID'],
    ['object', 'string', '"invoice"'],
    ['number', 'string|null', '請求書番号（確定後）'],
    ['status', 'enum', 'draft / open / paid / void'],
    ['past_due', 'boolean', '支払期限を過ぎた未払い'],
    ['title', 'string', '件名'],
    ['customer', 'object', 'name, honorific（御中 / 様）, contact, email, address'],
    ['lines', 'array', 'description, quantity, unit_amount_jpy, tax_rate（"10" / "8" / "0"）'],
    ['prices_include_tax', 'boolean', '単価が税込か'],
    ['subtotal_jpy / tax / total_jpy', '', '小計・税率ごとの税額（rate, base_jpy, tax_jpy）・合計'],
    ['issued_on / due_date', 'date', '発行日・支払期限'],
    ['hosted_invoice_url', 'string|null', '請求書・支払いページのURL（void では null）'],
    ['payment', 'string|null', '支払った決済のID'],
    ['notes / registration_number', 'string|null', '備考・適格請求書の登録番号'],
    ['metadata / livemode', '', '自由項目・本番かどうか'],
    ['sent_at / voided_at / created', 'datetime|null', '送付・無効化・作成日時'],
]) }}
{{ $ep('POST', '/v1/invoices', '請求書を作成（下書き。send: true で確定してメール送付まで）') }}
{{ $params([
    ['customer.name / customer.email', 'string', true, '宛名（100文字以内）・送付先'],
    ['customer.honorific', 'enum', false, '御中 / 様（既定 御中）'],
    ['customer.contact / customer.address', 'string', false, '担当者（60文字）・住所（200文字）'],
    ['lines', 'array', true, '1〜20行。description（100文字）, quantity（1〜99999）, unit_amount_jpy, tax_rate'],
    ['due_date', 'date', true, '支払期限（YYYY-MM-DD、今日以降）'],
    ['title', 'string', false, '件名（既定 請求書）'],
    ['prices_include_tax', 'boolean', false, '既定 false（税抜）'],
    ['issued_on', 'date', false, '発行日'],
    ['registration_number', 'string', false, 'T と13桁の数字'],
    ['notes', 'string', false, '1000文字以内'],
    ['send', 'boolean', false, 'true なら作成と同時に確定・送付'],
    ['metadata', 'object', false, '自由項目'],
]) }}
<p class="hint">合計は1円〜10,000,000円の範囲にしてください。</p>
{{ $ep('GET', '/v1/invoices', '一覧（status・limit・starting_after）') }}
{{ $ep('GET', '/v1/invoices/{id}', '1件取得') }}
{{ $ep('POST', '/v1/invoices/{id}', '下書きの変更（指定した項目だけ。lines は全体を置き換え）') }}
{{ $ep('DELETE', '/v1/invoices/{id}', '下書きの削除') }}
{{ $ep('POST', '/v1/invoices/{id}/finalize', '確定（メールは送らない）') }}
{{ $ep('POST', '/v1/invoices/{id}/send', 'メールで送付（下書きなら確定してから。再送も可）') }}
{{ $ep('POST', '/v1/invoices/{id}/void', '無効化（確定済み・未払いのもの）') }}
