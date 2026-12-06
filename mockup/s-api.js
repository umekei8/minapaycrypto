/* API reference (design draft for production). Source of truth at implementation time: OpenAPI 3.1 file. */
{
const {h, tbl, card, def} = MP;
const X = [['API','x-overview']], D = '決定', Q = '要確認';
const P = (rows) => tbl(['パラメータ','型','必須','説明'], rows.map(([n, t, r, d]) => [`<code>${n}</code>`, t, r ? '<b>必須</b>' : '任意', d]), {nofilter:true});
const F = (rows) => tbl(['フィールド','型','説明'], rows.map(([n, t, d]) => [`<code>${n}</code>`, t, d]), {nofilter:true});
const ep = (m, path, desc) => `<div class="ep"><span class="mth ${m.toLowerCase()}">${m}</span><code>${path}</code><span class="hint">${desc}</span></div>`;
const pre = s => `<pre>${h(s)}</pre>`;
const BASE = 'https://api.minapay-crypto.com/v1';

def('x-overview', 'api', 'API 概要', X, () => `<p>みなペイ Crypto API は REST 形式の API です。自社サイト・業務システムから、暗号資産決済の作成・状態確認・返金の記録・請求書の発行などを行えます。</p>
  ${card('基本情報', `<dl class="kv"><dt>ベースURL</dt><dd><code>${BASE}</code></dd><dt>形式</dt><dd>リクエスト：JSON（<code>Content-Type: application/json</code>）／レスポンス：JSON（UTF-8）</dd><dt>通信</dt><dd>HTTPS（TLS 1.2 以上）のみ</dd><dt>バージョン</dt><dd>URL の <code>/v1</code> ＋ 日付形式の <code>MinaPay-Version</code> ヘッダー（例 <code>2026-12-01</code>）</dd><dt>日時</dt><dd>ISO 8601（タイムゾーン付き）</dd><dt>金額</dt><dd>円は整数（<code>amount_jpy: 5500</code>）、暗号資産は精度を保つため<b>文字列</b>（<code>"0.00037811"</code>）</dd><dt>ID</dt><dd>種類ごとの接頭辞付き（<code>pay_</code> 決済、<code>rf_</code> 返金、<code>plink_</code> 決済リンク、<code>inv_</code> 請求書、<code>evt_</code> イベント）</dd></dl>`)}
  <h2>リソースと主なエンドポイント</h2>${tbl(['リソース','エンドポイント','説明'], [
    ['決済 Payment','<code>/v1/payments</code>','決済の作成・取得・一覧・取消'],
    ['返金記録 Refund','<code>/v1/payments/{id}/refunds</code>, <code>/v1/refunds</code>','加盟店が行った返金の記録（送金はしない）'],
    ['決済リンク Payment Link','<code>/v1/payment_links</code>','メールやSNSで送れる決済URL'],
    ['請求書 Invoice','<code>/v1/invoices</code>','請求書の作成・送付・無効化'],
    ['レート Rate','<code>/v1/rates</code>','現在の参考レート（3ソース平均）'],
    ['イベント Event','<code>/v1/events</code>','状態変化の履歴（Webhook と同じ内容）'],
    ['Webhook エンドポイント','<code>/v1/webhook_endpoints</code>','通知先 URL の登録・署名鍵の再発行'],
    ['アカウント','<code>/v1/account</code>','加盟店情報・受付通貨・決済モード（読み取り）']], {nofilter:true})}
  ${card('はじめての連携（最短手順）', `<ol style="margin:0;padding-left:20px;line-height:2"><li>加盟店管理画面 › <a href="#m-api">API・開発者</a> でテスト用の秘密キー（<code>sk_test_</code>）を発行</li><li><code>POST /v1/payments</code> で決済を作成し、返ってきた <code>checkout_url</code> にお客様を移動</li><li>Webhook <code>payment.confirmed</code> を受けて注文を確定（署名を必ず検証）</li><li>テストモードで動作を確認し、本番キー（<code>sk_live_</code>）に切り替え</li></ol>`)}`,
  [[D,'API は Stripe 型の設計（リソース指向・Bearer 認証・冪等キー・カーソル型ページング・署名付き Webhook・テストモード）に合わせます。'],[D,'本番実装時は OpenAPI 3.1 の定義ファイルを正とし、このページと SDK・サンプルはそこから生成します。'],[Q,'公式 SDK（PHP・Node.js など）を用意するか。EC カートのプラグイン（WooCommerce・EC-CUBE 等）が必要か。']]);

def('x-auth', 'api', '認証・共通仕様', [...X, ['認証・共通仕様','x-auth']], () => `<h2>APIキー</h2>${tbl(['キー','接頭辞','用途','置き場所'], [['公開キー','<code>pk_live_</code> / <code>pk_test_</code>','ブラウザのモーダル決済（決済の作成は不可）','フロントエンド可'],['秘密キー','<code>sk_live_</code> / <code>sk_test_</code>','すべての API 操作','サーバーのみ（公開禁止）'],['制限付きキー','<code>rk_live_</code>','権限を絞ったキー（例：読み取りのみ・返金記録のみ）','サーバーのみ']], {nofilter:true})}
  ${pre(`curl ${BASE}/payments \\
  -H "Authorization: Bearer sk_test_51Hx…" \\
  -H "MinaPay-Version: 2026-12-01"`)}
  <p class="hint">キーは加盟店管理画面で発行・ローテーション（旧キーを最大24時間併用）・失効できます。IP アドレス制限も設定できます。</p>
  <h2>冪等キー（二重作成の防止）</h2><p>POST には <code>Idempotency-Key</code> ヘッダー（最大255文字、UUID 推奨）を付けてください。同じキーで再送すると、24時間は最初の結果をそのまま返します。パラメータが異なる場合は <code>409 idempotency_conflict</code>。</p>
  <h2>ページング</h2><p>一覧系はカーソル方式です。<code>limit</code>（1〜100、既定 20）、<code>starting_after</code> / <code>ending_before</code>（オブジェクトID）。</p>${pre(`{
  "object": "list",
  "data": [ { "id": "pay_8Hk2…", … } ],
  "has_more": true,
  "url": "/v1/payments"
}`)}
  <h2>絞り込み・展開</h2><p>日時の範囲は <code>created[gte]</code>・<code>created[lt]</code>（Unix 秒または ISO 8601）。関連オブジェクトは <code>expand[]=refunds</code> のように展開できます。</p>
  <h2>メタデータ</h2><p>主なオブジェクトに <code>metadata</code>（キー最大50個、値500文字）を付けられます。注文番号など自社のIDを入れておくと突合が楽になります。</p>
  <h2>回数制限</h2><p>本番 100 リクエスト／秒、テスト 25 リクエスト／秒（加盟店ごと）。超過時は <code>429</code>。レスポンスヘッダー <code>RateLimit-Limit</code> / <code>RateLimit-Remaining</code> / <code>RateLimit-Reset</code> を返します。</p>
  <h2>リクエストID</h2><p>すべてのレスポンスに <code>Request-Id</code> ヘッダーを付けます。お問い合わせの際にお知らせください（管理画面の「APIログ」でも検索可）。</p>`,
  [[D,'バージョンは日付で固定され、加盟店ごとに初回利用時のバージョンを記録します。互換性を壊す変更は新しい日付バージョンでのみ行い、ヘッダーで切り替えます。'],[Q,'回数制限の値（案：本番100/秒）。']]);

def('x-errors', 'api', 'エラー', [...X, ['エラー','x-errors']], () => `<p>エラーは HTTP ステータスと、共通の <code>error</code> オブジェクトで返します。</p>${pre(`HTTP/1.1 400 Bad Request
Request-Id: req_7Yc1…

{
  "error": {
    "type": "invalid_request_error",
    "code": "amount_too_small",
    "message": "amount_jpy must be at least 100.",
    "param": "amount_jpy",
    "doc_url": "https://docs.minapay-crypto.com/errors#amount_too_small"
  }
}`)}
  ${tbl(['HTTP','type','意味'], [['400','invalid_request_error','パラメータの誤り'],['401','authentication_error','キーが無い・無効'],['403','permission_error','キーの権限不足・加盟店が停止中'],['404','invalid_request_error','対象が存在しない'],['409','idempotency_error','冪等キーの競合'],['422','payment_state_error','今の状態ではできない操作（例：確定済みの取消）'],['429','rate_limit_error','回数制限を超えた'],['500/503','api_error','当社側の障害（冪等キー付きで再試行してください）']], {nofilter:true})}
  <h2>主なエラーコード</h2>${tbl(['code','説明'], [['amount_too_small / amount_too_large','金額が範囲外（1件 ¥100〜¥1,000,000 の案）'],['currency_not_enabled','加盟店が受け付けていない通貨'],['wallet_not_registered','その通貨の受取ウォレットが未登録'],['merchant_suspended','加盟店が利用停止中'],['payment_expired','期限切れの決済への操作'],['payment_not_cancelable','送金検知後の決済は取消不可'],['refund_exceeds_payment','返金記録の合計が決済額を超える'],['tx_hash_invalid','TxHash の形式が通貨と合わない']], {nofilter:true})}`, [[Q,'1件あたりの金額の上限・下限。']]);

def('x-payments', 'api', '決済 Payment', [...X, ['決済','x-payments']], () => `<h2>Payment オブジェクト</h2>${F([
  ['id','string','pay_ で始まるID'],['object','string','"payment"'],['status','enum','下の「状態」参照'],['amount_jpy','integer','請求額（円）'],['currency','enum|null','BTC / ETH / SOL / XRP / JPYC。お客様が選ぶまでは null'],['crypto_amount','string|null','請求数量（識別用の端数を含む）'],['rate_jpy','string|null','適用レート（1単位あたり円）。通貨選択から15分固定'],['network','string|null','bitcoin / ethereum / solana / xrpl'],['pay_to','object|null','<code>address</code>、XRP は <code>destination_tag</code>、SOL は <code>reference</code>'],['received_amount','string','受け取った数量の合計'],['confirmations','object','<code>current</code> / <code>required</code>（決済モードで決まる）'],['mode','enum','speed / normal / security'],['platform_fee','object','<code>payer</code>（merchant / customer）、<code>amount_crypto</code>'],['refund_status','enum','none / pending / partially_refunded / refunded（返金記録から計算）'],['transactions','array','<code>tx_hash</code>, <code>amount</code>, <code>from</code>, <code>detected_at</code>'],['checkout_url','string','決済ページのURL'],['description','string','お客様に表示する内容'],['order_id','string','加盟店側の注文番号'],['customer_email','string|null','領収書・返金連絡の送付先'],['success_url / cancel_url','string','決済後の戻り先'],['expires_at','datetime','支払期限（作成から既定60分、通貨選択後15分）'],['detected_at / confirmed_at','datetime|null','受付・確定の日時'],['metadata','object','自由項目'],['livemode','boolean','本番なら true'],['created','datetime','作成日時']])}
  <h2>状態（status）</h2>${tbl(['値','意味','次の状態'], [['requires_currency','作成直後。お客様の通貨選択待ち','awaiting_payment, expired, canceled'],['awaiting_payment','通貨選択済み。送金待ち（レート固定中）','detected, underpaid, expired, canceled'],['detected','送金を検知（受付済み）。承認待ち','confirmed, underpaid, failed'],['confirmed','必要な承認数に到達＝確定','—（取消不可。返金は記録で対応）'],['underpaid','不足入金（不足分の追加送金を待つ）','detected, expired'],['overpaid','過剰入金で確定（差額は返金記録で対応）','—'],['expired','期限切れ','—'],['canceled','送金前に取消','—'],['failed','チェーン上で無効になった（ブロック再編成など）','—']], {nofilter:true})}
  <h2>決済を作成</h2>${ep('POST','/v1/payments','決済を作成し、決済ページのURLを返します')}
  ${P([['amount_jpy','integer',1,'請求額（円）'],['currency','enum',0,'通貨を指定すると選択画面を省略。指定しなければお客様が選ぶ'],['allowed_currencies','array',0,'選べる通貨を絞る'],['mode','enum',0,'speed / normal / security（省略時は加盟店設定）'],['platform_fee_payer','enum',0,'merchant / customer（省略時は加盟店設定）'],['description','string',0,'内容（最大255文字）'],['order_id','string',0,'注文番号'],['customer_email','string',0,'メールアドレス'],['success_url','string',0,'完了後の戻り先'],['cancel_url','string',0,'キャンセル時の戻り先'],['expires_in','integer',0,'有効期限（秒、300〜86400）'],['metadata','object',0,'自由項目']])}
  ${pre(`curl ${BASE}/payments \\
  -H "Authorization: Bearer sk_test_51Hx…" \\
  -H "Idempotency-Key: 4f9c2c1e-6c0e-4a8d-9f1b-0d6a1c2e7b33" \\
  -H "Content-Type: application/json" \\
  -d '{
    "amount_jpy": 5500,
    "description": "オリジナルTシャツ",
    "order_id": "10023",
    "customer_email": "buyer@example.com",
    "success_url": "https://shop.example.com/thanks",
    "metadata": { "cart_id": "c_88721" }
  }'`)}
  ${pre(`201 Created
{
  "id": "pay_8Hk2QzLm",
  "object": "payment",
  "status": "requires_currency",
  "amount_jpy": 5500,
  "currency": null,
  "crypto_amount": null,
  "mode": "normal",
  "platform_fee": { "payer": "merchant", "amount_crypto": null },
  "refund_status": "none",
  "checkout_url": "https://pay.minapay-crypto.com/c/pay_8Hk2QzLm",
  "expires_at": "2026-12-06T13:00:00+09:00",
  "metadata": { "cart_id": "c_88721" },
  "livemode": false,
  "created": "2026-12-06T12:00:00+09:00"
}`)}
  <h2>決済を取得</h2>${ep('GET','/v1/payments/{id}','最新の状態を返します（<code>expand[]=refunds</code> 可）')}
  ${pre(`{
  "id": "pay_8Hk2QzLm",
  "status": "confirmed",
  "currency": "BTC",
  "crypto_amount": "0.00037811",
  "rate_jpy": "14552300",
  "network": "bitcoin",
  "pay_to": { "address": "bc1q…7k2m" },
  "received_amount": "0.00037811",
  "confirmations": { "current": 1, "required": 1 },
  "transactions": [
    { "tx_hash": "9f3c…a81e", "amount": "0.00037811", "from": "bc1p…3hq0",
      "detected_at": "2026-12-06T12:03:41+09:00" }
  ],
  "detected_at": "2026-12-06T12:03:41+09:00",
  "confirmed_at": "2026-12-06T12:14:05+09:00",
  "refund_status": "none",
  …
}`)}
  <h2>決済の一覧</h2>${ep('GET','/v1/payments','新しい順')}${P([['status','enum',0,'状態で絞り込み'],['currency','enum',0,'通貨'],['refund_status','enum',0,'返金状況'],['order_id','string',0,'注文番号'],['created[gte] / created[lt]','datetime',0,'作成日時の範囲'],['limit / starting_after / ending_before','—',0,'ページング']])}
  <h2>決済を取消</h2>${ep('POST','/v1/payments/{id}/cancel','送金を検知する前（requires_currency / awaiting_payment）だけ取消できます')}
  <div class="alert w">送金を検知した後の決済は取り消せません（暗号資産の送金は戻せないため）。返金が必要な場合は、加盟店が個別に返金し「返金記録」を登録してください。</div>`,
  [[D,'不足入金・過剰入金・期限後の入金も状態として返します。過剰分・期限後分の返還は返金記録で管理します。'],[Q,'決済ページの有効期限の既定値（案：作成から60分、通貨選択後15分）。']]);

def('x-refunds', 'api', '返金記録 Refund', [...X, ['返金記録','x-refunds']], () => `<div class="alert i">ノンカストディのため、API で返金の<b>送金はできません</b>。加盟店が自分のウォレット・現金・振込などで返金した内容を記録する API です。記録すると決済の <code>refund_status</code> が更新されます。</div>
  <h2>Refund オブジェクト</h2>${F([['id','string','rf_ で始まるID'],['object','string','"refund"'],['payment','string','元の決済ID'],['status','enum','pending（対応中）/ succeeded（返金済）/ canceled（取消済）'],['amount_jpy','integer','返金額（円・記録用）'],['method','enum','crypto / cash / bank_transfer / other'],['crypto','object|null','method=crypto のとき：<code>currency</code>, <code>amount</code>, <code>to_address</code>, <code>from_address</code>, <code>tx_hash</code>, <code>sent_at</code>'],['chain_verification','object|null','TxHash の照合結果：<code>status</code>（pending / matched / mismatch / not_found）, <code>checked_at</code>'],['reason','enum','requested_by_customer / defective / overpayment / duplicate / late_payment / other'],['memo','string','社内メモ（最大2000文字）'],['notify_customer','boolean','お客様に返金完了メールを送るか'],['created_by','string','記録した人（API キーまたは担当者）'],['metadata','object','自由項目'],['created / updated','datetime','日時']])}
  <h2>返金を記録</h2>${ep('POST','/v1/payments/{id}/refunds','確定済み（confirmed / overpaid）の決済に記録できます')}
  ${P([['amount_jpy','integer',1,'返金額（円）。記録の合計は決済額を超えられません'],['method','enum',1,'crypto / cash / bank_transfer / other'],['status','enum',0,'pending / succeeded（既定 succeeded）'],['crypto.currency','enum',0,'method=crypto のとき必須'],['crypto.amount','string',0,'返金した数量'],['crypto.to_address','string',0,'返金先（お客様）'],['crypto.tx_hash','string',0,'succeeded のとき推奨。入力するとチェーン照合を行う'],['reason','enum',0,'理由'],['memo','string',0,'メモ'],['notify_customer','boolean',0,'既定 false'],['metadata','object',0,'自由項目']])}
  ${pre(`curl ${BASE}/payments/pay_8Hk2QzLm/refunds \\
  -H "Authorization: Bearer sk_test_51Hx…" \\
  -H "Idempotency-Key: 9b7e…" \\
  -H "Content-Type: application/json" \\
  -d '{
    "amount_jpy": 5500,
    "method": "crypto",
    "crypto": { "currency": "BTC", "amount": "0.00037811",
                "to_address": "bc1q…9x8w", "tx_hash": "4be1…d07c" },
    "reason": "requested_by_customer",
    "memo": "注文 10023 キャンセル"
  }'`)}
  ${pre(`201 Created
{
  "id": "rf_3NcA81",
  "object": "refund",
  "payment": "pay_8Hk2QzLm",
  "status": "succeeded",
  "amount_jpy": 5500,
  "method": "crypto",
  "crypto": { "currency": "BTC", "amount": "0.00037811", "to_address": "bc1q…9x8w",
              "from_address": null, "tx_hash": "4be1…d07c", "sent_at": null },
  "chain_verification": { "status": "pending", "checked_at": null },
  "reason": "requested_by_customer",
  "memo": "注文 10023 キャンセル",
  "created": "2026-12-07T10:20:00+09:00"
}`)}
  <h2>その他の操作</h2>${ep('GET','/v1/refunds/{id}','取得')}${ep('GET','/v1/refunds','一覧（payment・status・method・created で絞り込み）')}${ep('POST','/v1/refunds/{id}','更新（status・tx_hash・memo など。変更履歴は残る）')}${ep('POST','/v1/refunds/{id}/cancel','記録の取消（<code>cancellation_reason</code> 必須。削除はできない）')}`,
  [[D,'返金記録は削除不可。取消と変更履歴で監査できるようにします。'],[D,'TxHash を受け取ったら非同期でチェーンを照合し、結果を refund.verified / refund.verification_failed イベントで通知します。']]);

def('x-links', 'api', '決済リンク・請求書', [...X, ['決済リンク・請求書','x-links']], () => `<h2>決済リンク</h2>${ep('POST','/v1/payment_links','繰り返し使える、または1回限りの決済URLを作成')}${P([['amount_jpy','integer',1,'金額'],['description','string',1,'内容'],['reusable','boolean',0,'true なら何回でも使える（既定 false）'],['expires_at','datetime',0,'有効期限'],['customer_email','string',0,'指定するとメールで送付']])}${ep('GET','/v1/payment_links/{id}','取得（このリンクで作られた決済の一覧を含む）')}${ep('POST','/v1/payment_links/{id}/deactivate','無効化')}
  <h2>請求書</h2>${ep('POST','/v1/invoices','下書きを作成')}${P([['customer','object',1,'<code>name</code>, <code>email</code>, <code>address</code>'],['lines','array',1,'<code>description</code>, <code>quantity</code>, <code>unit_amount_jpy</code>, <code>tax_rate</code>（10 / 8 / 0）'],['due_date','date',1,'支払期限'],['notes','string',0,'備考'],['send','boolean',0,'true なら作成と同時に送付']])}
  ${ep('POST','/v1/invoices/{id}/finalize','確定（番号の採番・PDF作成）')}${ep('POST','/v1/invoices/{id}/send','お客様にメール送付')}${ep('POST','/v1/invoices/{id}/void','無効化（支払い前のみ）')}${ep('GET','/v1/invoices/{id}/pdf','PDF を取得')}
  <p class="hint">請求書の状態：draft → open（送付済）→ paid ／ void。支払いは請求書ごとに作られる Payment で行われます。</p>`, [[Q,'加盟店が発行する請求書に、加盟店のインボイス登録番号を載せる欄が必要か。']]);

def('x-rates', 'api', 'レート・イベント', [...X, ['レート・イベント','x-rates']], () => `<h2>レート</h2>${ep('GET','/v1/rates','現在の参考レート')}${pre(`{
  "object": "rate_set",
  "base": "JPY",
  "rates": {
    "BTC":  { "rate_jpy": "14552300", "sources": ["coingecko", "coinmarketcap", "bitflyer"] },
    "ETH":  { "rate_jpy": "512367",   "sources": ["coingecko", "coinmarketcap", "bitflyer"] },
    "SOL":  { "rate_jpy": "21470",    "sources": ["coingecko", "coinmarketcap"] },
    "XRP":  { "rate_jpy": "342.1",    "sources": ["coingecko", "coinmarketcap", "bitflyer"] },
    "JPYC": { "rate_jpy": "1",        "sources": ["fixed"] }
  },
  "as_of": "2026-12-06T12:00:00+09:00"
}`)}<p class="hint">参考値です。実際の請求数量は決済ごとに固定されたレート（Payment の <code>rate_jpy</code>）で決まります。</p>
  <h2>イベント</h2>${ep('GET','/v1/events','直近30日のイベント（type・created で絞り込み）')}${ep('GET','/v1/events/{id}','取得')}<p>Webhook で届く内容と同じです。Webhook を取りこぼした場合の再取得に使えます。</p>`, []);

def('x-webhooks', 'api', 'Webhook', [...X, ['Webhook','x-webhooks']], () => `<p>状態が変わると、登録した URL に <code>POST</code> で通知します。注文の確定・発送は <code>payment.confirmed</code> を受けてから行ってください。</p>
  <h2>イベント一覧</h2>${tbl(['type','タイミング'], [['payment.created','決済を作成'],['payment.currency_selected','お客様が通貨を選び、数量とレートが固定'],['payment.detected','送金を検知（受付）。まだ確定ではない'],['payment.confirmed','確定。<b>商品の確定・発送はこれを待つ</b>'],['payment.underpaid','不足入金'],['payment.overpaid','過剰入金で確定'],['payment.expired','期限切れ'],['payment.canceled','取消'],['payment.failed','チェーン上で無効化'],['payment.confirmation_delayed','承認が遅れている（BTC 120分、その他30分）'],['refund.created / refund.updated / refund.canceled','返金記録の登録・更新・取消'],['refund.verified / refund.verification_failed','TxHash のチェーン照合結果'],['invoice.sent / invoice.paid / invoice.voided','請求書']], {nofilter:true})}
  <h2>送信内容</h2>${pre(`POST https://shop.example.com/webhooks/minapay
MinaPay-Signature: t=1765000445,v1=5257a869e7ecebeda32affa62cdca3fa51cad7e77a0e56ff536d0ce8e108d8bd

{
  "id": "evt_1QzX…",
  "object": "event",
  "type": "payment.confirmed",
  "api_version": "2026-12-01",
  "created": "2026-12-06T12:14:05+09:00",
  "livemode": true,
  "data": { "object": { "id": "pay_8Hk2QzLm", "object": "payment", "status": "confirmed", … } }
}`)}
  <h2>署名の検証（必須）</h2><p><code>v1</code> = HMAC-SHA256（エンドポイントの署名鍵, <code>t + "." + 生のリクエストボディ</code>）。時刻のずれは5分まで許容し、それ以外は拒否してください。</p>
  ${pre(`<?php
$payload = file_get_contents('php://input');
$header  = $_SERVER['HTTP_MINAPAY_SIGNATURE'] ?? '';
parse_str(str_replace(',', '&', $header), $sig);          // t=..., v1=...
$expected = hash_hmac('sha256', $sig['t'] . '.' . $payload, getenv('MINAPAY_WEBHOOK_SECRET'));
if (!hash_equals($expected, $sig['v1'] ?? '') || abs(time() - (int)$sig['t']) > 300) {
    http_response_code(400); exit;
}
$event = json_decode($payload, true);
// Deduplicate by $event['id'] before processing.
http_response_code(200);`)}
  <h2>再送とルール</h2><ul style="line-height:1.9"><li>2xx 以外・10秒以内に応答が無い場合は失敗とし、指数的に間隔を空けて<b>3日間で最大16回</b>再送します。</li><li>同じイベントが複数回届くことがあります。<code>event.id</code> で重複を除いてください。</li><li>届く順番は保証しません。必要なら <code>GET /v1/payments/{id}</code> で最新状態を確認してください。</li><li>失敗が続くエンドポイントは管理画面とメールでお知らせし、5日間失敗が続くと自動で無効化します。</li></ul>
  <h2>エンドポイントの管理</h2>${ep('POST','/v1/webhook_endpoints','登録（<code>url</code>, <code>enabled_events[]</code>）。署名鍵 <code>whsec_…</code> は作成時のみ表示')}${ep('GET','/v1/webhook_endpoints','一覧')}${ep('POST','/v1/webhook_endpoints/{id}','更新・無効化')}${ep('POST','/v1/webhook_endpoints/{id}/rotate_secret','署名鍵の再発行（旧鍵を最大24時間併用）')}${ep('DELETE','/v1/webhook_endpoints/{id}','削除')}`,
  [[D,'加盟店管理画面に Webhook の送信ログ（リクエスト・レスポンス・再送）を表示し、手動で再送できるようにします。']]);

def('x-sandbox', 'api', 'テストモード', [...X, ['テストモード','x-sandbox']], () => `<p>テストキー（<code>sk_test_</code>）で作ったデータは本番と完全に分かれ、ブロックチェーンも使いません。決済ページに「テスト」と表示され、状態を再現する操作ができます。</p>
  ${tbl(['再現したい状態','方法'], [['送金を検知','決済ページの「送金を検知」ボタン、または <code>POST /v1/test/payments/{id}/detect</code>'],['確定','「確定」ボタン、または <code>POST /v1/test/payments/{id}/confirm</code>'],['不足入金','<code>POST /v1/test/payments/{id}/detect</code> に <code>amount</code> を少なく指定'],['過剰入金','同じく多く指定'],['承認の遅延','<code>POST /v1/test/payments/{id}/delay</code>'],['期限切れ','<code>POST /v1/test/payments/{id}/expire</code>'],['返金の照合結果','テスト用 TxHash <code>test_ok_…</code> は matched、<code>test_ng_…</code> は mismatch']], {nofilter:true})}
  <p class="hint">テストの Webhook も実際に送信されます。ローカル開発ではトンネル（ngrok など）で受け取ってください。</p>`, [[D,'別のテスト用アカウントは作らず、同じアカウントのテストキーで完結させます。']]);

def('x-terminal', 'api', '端末API（内部）', [...X, ['端末API','x-terminal']], () => `<p>Android 端末アプリとサーバーの連携用です（加盟店には公開しません）。認証はアクティベート時に発行する端末トークン（端末ごと・失効可能）。</p>${tbl(['メソッド','パス','用途'], [['POST','/terminal/v1/activate','アクティベートキー＋加盟店ログインで端末を有効化し、端末トークンを発行'],['GET','/terminal/v1/config','店舗名・受取ウォレット（表示用）・決済モード・使える通貨・利用料の負担者'],['GET','/terminal/v1/rates','サーバーの平均レート（1分ごとに取得、入力画面の目安表示用）'],['POST','/terminal/v1/payments','決済を作成（数量・端数・宛先タグ・reference・レート固定はサーバーで決定）'],['GET','/terminal/v1/payments/{id}','状態・承認数（端末は数秒ごとに取得、または WebSocket）'],['GET','/terminal/v1/payments','取引履歴'],['POST','/terminal/v1/payments/{id}/cancel','送金前の取消'],['POST','/terminal/v1/heartbeat','稼働状況・アプリ版・プリンター状態'],['POST','/terminal/v1/logout','端末トークンの失効']], {nofilter:true})}`,
  [[D,'決済の作成と監視をサーバー側に移し、端末は表示と印刷に専念します。端末の電源が切れても承認待ちの追跡が続きます。'],[Q,'端末が通信できないときは決済不可とする案です。よいか。']]);
}
