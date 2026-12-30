<?php

namespace App\Http\Api\Docs;

use App\Models\WebhookEndpoint;
use App\Support\PaymentView;

/**
 * The content of the single-page API reference (/docs/api): guides, objects and endpoints, in reading order.
 * Endpoints carry their parameters, a request example (turned into curl / PHP / Node code by CodeSamples)
 * and an example response (ApiExamples). ApiReferenceTest checks that every v1 route is here and that every
 * example matches openapi.json.
 *
 * Text is Japanese for merchants. `desc` values are trusted HTML written here (never user input).
 */
class ApiReference
{
    /** @return list<array{title: string, items: list<array>}> */
    public static function groups(): array
    {
        $pay = 'pay_3fQ9xKc2LmT8xVwN7aRb';
        $page = [['limit', 'integer', false, '1〜100（既定 20）'], ['starting_after', 'string', false, 'この ID より後（古い方）を返す。直前のページの最後の ID']];

        return [
            ['title' => 'はじめに', 'items' => [
                self::guide('intro', '概要', 'はじめに', aside: [['title' => '最初の決済を作る', 'sample' => [
                    'method' => 'POST', 'route' => '/v1/payments', 'idem' => 'order-10023',
                    'body' => ['amount_jpy' => 5500, 'description' => 'オリジナルTシャツ（白・M）', 'order_id' => '10023',
                        'success_url' => 'https://shop.example.com/thanks', 'cancel_url' => 'https://shop.example.com/cart'],
                    'sdk' => ['payments.create', ['{body}', '{idem}'], 'payment'],
                ]]]),
                self::guide('auth', '認証・APIキー', '認証', aside: [['title' => 'キーを付けて呼ぶ', 'sample' => [
                    'method' => 'GET', 'route' => '/v1/account', 'sdk' => ['account', [], 'account']]]]),
                self::guide('idempotency', '冪等キー', '冪等キー（二重作成の防止）', aside: [['title' => '同じキーで再送すると、最初の応答が返る', 'text' => "HTTP/1.1 201 Created\nIdempotent-Replayed: true\nRequest-Id: req_9Rk2Wm4Qx7Vb\nX-RateLimit-Limit: 100\nX-RateLimit-Remaining: 99"]]),
                self::guide('pagination', '一覧・ページ送り', '一覧・ページ送り', aside: [['title' => '一覧の形', 'json' => ['object' => 'list', 'data' => [['id' => 'pay_8Hk2Vb6QnR1sTq4xLm2C', 'object' => 'payment', '…' => '…']], 'has_more' => true, 'url' => '/v1/payments']]]),
                self::guide('metadata', 'メタデータ', 'メタデータ'),
                self::guide('errors', 'エラー', 'エラー', aside: [['title' => 'エラーの形', 'text' => "HTTP/1.1 400 Bad Request\nRequest-Id: req_7Yc1Pn3Kd8Wq\n\n".self::json(ApiExamples::get('Error', ''))]]),
                self::guide('limits', '回数制限・リクエストID', '回数制限・リクエストID', aside: [['title' => '429 のとき', 'text' => "HTTP/1.1 429 Too Many Requests\nRetry-After: 1\nX-RateLimit-Limit: 100\nX-RateLimit-Remaining: 0"]]),
                self::guide('webhooks', 'Webhook の受け取り', 'Webhook の受け取り', aside: [
                    ['title' => '届く通知', 'text' => "POST https://shop.example.com/webhooks/minapay\nContent-Type: application/json\nMinaPay-Signature: t=1765170842,v1=5257a869e7ecebeda32affa62cdca3fa51cad7e77a0e56ff536d0ce8e108d8bd\nUser-Agent: MinaPay-Webhooks/1.0"],
                    ['title' => '署名を確かめる', 'webhook' => true],
                ]),
                self::guide('testing', 'テストモード', 'テストモード'),
                self::guide('sdks', 'SDK・プラグイン', 'SDK・プラグイン・OpenAPI'),
            ]],

            ['title' => '決済', 'items' => [
                self::object('payment', 'Payment オブジェクト', 'Payment', '1回の支払いです。お客様は決済ページ（<code>checkout_url</code>）で通貨を選び、表示された数量を送金します。当社がチェーンを見張り、必要な承認数に達すると <code>confirmed</code> になります。', [
                    ['id', 'string', 'pay_ で始まる ID'],
                    ['status', 'enum', 'requires_currency（通貨の選択待ち）/ awaiting_payment（送金待ち。レート固定中）/ detected（送金を検知。承認待ち）/ confirmed（確定）/ underpaid（不足入金）/ overpaid（過剰入金で確定）/ expired / canceled / failed（検知した送金がチェーン上で無効になった。取り消し、または承認されないまま消失）'],
                    ['amount_jpy', 'integer', '商品代金（円）'],
                    ['total_jpy', 'integer', 'お客様の支払額（円）。利用料をお客様が負担するときは amount_jpy + platform_fee.amount_jpy'],
                    ['currency', 'string', implode(' / ', PaymentView::publicCoins()).'。お客様が選ぶまでは null'],
                    ['crypto_amount', 'string', '請求数量（送金を見分けるための端数を含む）'],
                    ['rate_jpy', 'string', '適用レート（1単位あたりの円）'],
                    ['network', 'string', 'bitcoin / ethereum / solana / xrpl'],
                    ['pay_to', 'object', 'address。XRP は destination_tag、SOL は reference も'],
                    ['payment_uri', 'string', 'ウォレット用の URI（QRコードの中身）。テストモードでは null'],
                    ['received_amount', 'string', '受け取った数量の合計'],
                    ['confirmations', 'object', 'current / required（必要数は決済モードと通貨で決まる）'],
                    ['mode', 'enum', 'speed / normal / security'],
                    ['platform_fee', 'object', 'payer（merchant / customer）と amount_jpy（お客様負担のときの利用料・税込。加盟店負担なら 0）'],
                    ['refund_status', 'enum', 'none / pending / partial / full（返金記録から計算）'],
                    ['description', 'string', 'お客様に表示する内容'],
                    ['order_id', 'string', '加盟店側の注文番号'],
                    ['expires_at', 'datetime', '支払期限'],
                    ['rate_locked_until', 'datetime', 'レートの固定期限（通貨を選んでから15分）'],
                    ['detected_at · confirmed_at', 'datetime', '送金の検知・確定の日時'],
                    ['metadata', 'object', '自由項目'],
                    ['livemode', 'boolean', '本番なら true'],
                    ['transactions', 'array', 'tx_hash, amount, from, confirmations, status（pending 承認待ち / confirmed 承認済み / late 期限切れ後の入金 / dropped チェーン上で無効）, detected_at。決済の取得・作成・更新で返し、一覧（GET /v1/payments）には含みません'],
                    ['channel', 'enum', '作成元：api / link / invoice / tag / terminal'],
                    ['checkout_url', 'string', '決済ページの URL（端末決済では null）'],
                    ['customer_email', 'string', '支払い完了メールの送付先'],
                    ['success_url · cancel_url', 'string', '決済後・取消時の戻り先'],
                ], 'Payment@confirmed', note: '商品の確定・発送は <code>confirmed</code>（または <code>overpaid</code>）になってから行ってください。必要な承認数が 0 の通貨・決済モード（例：speed）では、送金の検知で確定になります。'),
                self::endpoint('payments.create', 'POST', '/v1/payments', '決済を作成', '決済を作り、決済ページの URL（<code>checkout_url</code>）を返します。お客様をその URL に案内してください。支払いが終わると決済ページは3秒後に <code>success_url</code> に戻り、Webhook <code>payment.confirmed</code> が届きます。', [
                    ['amount_jpy', 'integer', true, '金額（円）。1〜10,000,000'],
                    ['currency', 'string', false, '指定すると作成と同時に数量・レートを固定（awaiting_payment）。省略するとお客様が決済ページで選びます'],
                    ['description', 'string', false, 'お客様に表示する内容（255文字まで）'],
                    ['order_id', 'string', false, '加盟店側の注文番号（64文字まで）'],
                    ['customer_email', 'string', false, '支払い完了メールの送付先'],
                    ['success_url', 'string', false, '支払い後の戻り先（http / https）。payment_id・status・order_id をクエリに付けて戻します'],
                    ['cancel_url', 'string', false, 'お客様が支払いをやめたときの戻り先'],
                    ['expires_in', 'integer', false, '支払期限（秒）。300〜86,400、既定 3,600。通貨を選んだあとはレート固定の15分が期限'],
                    ['mode', 'enum', false, 'speed / normal / security（省略時は加盟店の設定）'],
                    ['platform_fee_payer', 'enum', false, 'merchant / customer（省略時は加盟店の設定）'],
                    ['metadata', 'object', false, '自由項目'],
                ], ['idem' => 'order-10023', 'body' => ['amount_jpy' => 5500, 'description' => 'オリジナルTシャツ（白・M）', 'order_id' => '10023', 'customer_email' => 'taro@example.com',
                    'success_url' => 'https://shop.example.com/thanks', 'cancel_url' => 'https://shop.example.com/cart', 'metadata' => ['cart_id' => 'c_88123']],
                    'sdk' => ['payments.create', ['{body}', '{idem}'], 'payment']],
                    [201, 'Payment'], ['invalid_amount', 'currency_not_available', 'wallet_not_registered', 'initial_fee_unpaid', 'idempotency_conflict'],
                    note: 'お客様が success_url に戻ってきたことは、支払いの証明になりません。必ず Webhook か「決済を取得」で状態を確かめてください。'),
                self::endpoint('payments.retrieve', 'GET', '/v1/payments/{id}', '決済を取得', '1件を取得します（<code>transactions</code> を含む）。送金待ち・承認待ちの決済は、チェーンの状態を確かめてから返します。', [],
                    ['path' => ['id' => $pay], 'sdk' => ['payments.retrieve', ['{id}'], 'payment']], [200, 'Payment@confirmed']),
                self::endpoint('payments.list', 'GET', '/v1/payments', '決済の一覧', '新しい順に返します。', [...$page,
                    ['ending_before', 'string', false, 'この ID より前（新しい方）を返す'],
                    ['status', 'enum', false, '状態で絞り込み'], ['currency', 'string', false, '通貨で絞り込み'], ['order_id', 'string', false, '注文番号で絞り込み'],
                    ['created[gte] · created[lt]', 'string', false, '作成日時の範囲（Unix 秒または ISO 8601）'],
                ], ['query' => ['status' => 'confirmed', 'limit' => 20], 'sdk' => ['payments.all', ['{query}'], 'payments']], [200, 'list:Payment@confirmed|/v1/payments'], in: 'query'),
                self::endpoint('payments.update', 'POST', '/v1/payments/{id}', '決済を変更', '説明・メタデータを変えるか、自社の画面で選んだ通貨を決めます。どれも指定しないと <code>400 parameter_missing</code>。', [
                    ['currency', 'string', false, '通貨を選んでいない決済（requires_currency）だけ。選ぶと数量・送金先が決まり、15分のレート固定が始まります'],
                    ['description', 'string', false, '255文字まで。null で消す'],
                    ['metadata', 'object', false, '既存の metadata にまとめます。値を null か "" にしたキーは削除（合計50件まで）'],
                ], ['path' => ['id' => $pay], 'body' => ['currency' => 'BTC'], 'sdk' => ['payments.update', ['{id}', '{body}'], 'payment']], [200, 'Payment@awaiting'], ['parameter_missing', 'invalid_state']),
                self::endpoint('payments.cancel', 'POST', '/v1/payments/{id}/cancel', '決済を取り消す', '送金を検知する前だけ取り消せます。検知した後は <code>422 payment_not_cancelable</code>。返金が必要なときは、お客様に返金してから返金記録を登録してください。', [],
                    ['path' => ['id' => $pay], 'sdk' => ['payments.cancel', ['{id}'], 'payment']], [200, 'Payment@canceled'], ['payment_not_cancelable']),
                self::endpoint('payments.qr', 'GET', '/v1/payments/{id}/qr', '支払いQRコード', '<code>payment_uri</code> のQRコードを SVG（<code>image/svg+xml</code>）で返します。自社の画面にQRコードを出すときに使えます。通貨を選ぶ前や、テストモードの決済では <code>422 payment_unexpected_state</code>。', [
                    ['size', 'integer', false, '120〜1024（既定 320）'], ['margin', 'integer', false, '0〜8（既定 2）'],
                ], ['path' => ['id' => $pay], 'query' => ['size' => 320], 'sdk' => ['payments.qrSvg', ['{id}'], 'svg']], [200, null], in: 'query'),
            ]],

            ['title' => '返金記録', 'items' => [
                self::object('refund', 'Refund オブジェクト', 'Refund', 'みなペイ Crypto はお客様の資金を預からない（ノンカストディ）ため、API で返金の<b>送金はできません</b>。加盟店がお客様に返金したあと、その内容をここに記録します。記録すると決済の <code>refund_status</code> が変わります。', [
                    ['id', 'string', 'RF- で始まる番号'], ['payment', 'string', '対象の決済 ID'],
                    ['status', 'enum', 'pending（返金予定）/ succeeded（返金済み）/ canceled（記録を取消）'],
                    ['amount_jpy', 'integer', '返金額（円）'], ['scope', 'enum', 'full（決済額以上）/ partial'],
                    ['method', 'enum', 'crypto / cash / bank_transfer / other'],
                    ['crypto', 'object', 'method が crypto のとき：currency, amount, to_address, tx_hash'],
                    ['chain_verification', 'object', 'tx_hash を入れたとき：status（pending / matched / mismatch / not_found）, checked_at'],
                    ['reason', 'enum', 'requested_by_customer / defective / overpayment / duplicate / late_payment / other'],
                    ['memo', 'string', '社内メモ'], ['notify_customer', 'boolean', 'お客様への通知を希望したか'],
                    ['customer_notified_at', 'datetime', 'お客様に通知した日時'], ['created_by', 'enum', 'api / dashboard'],
                    ['cancellation_reason', 'string', '取消の理由'], ['refunded_at', 'date', '返金した日'],
                ], 'Refund'),
                self::endpoint('refunds.create', 'POST', '/v1/payments/{id}/refunds', '返金を記録', '送金を受け取った決済（confirmed / overpaid / underpaid / 受取のある expired）だけ記録できます。記録の合計が決済額を超えると <code>422 refund_exceeds_payment</code>。', [
                    ['amount_jpy', 'integer', true, '返金額（円）。1〜10,000,000'],
                    ['method', 'enum', true, 'crypto / cash / bank_transfer / other'],
                    ['crypto.currency', 'enum', false, 'method が crypto のとき必須'],
                    ['crypto.amount', 'string', false, 'method が crypto のとき必須。送った数量'],
                    ['crypto.to_address', 'string', false, '返金先アドレス（通貨の形式を確かめます）'],
                    ['crypto.tx_hash', 'string', false, '入れるとチェーン上の送金と照合し、refund.verified / refund.verification_failed で知らせます'],
                    ['status', 'enum', false, 'pending / succeeded（既定 succeeded）'],
                    ['reason', 'enum', false, '既定 requested_by_customer'],
                    ['refunded_at', 'date', false, '返金した日（今日以前。succeeded で省略すると今日）'],
                    ['memo', 'string', false, '2,000文字まで'], ['notify_customer', 'boolean', false, 'お客様への通知を希望'], ['metadata', 'object', false, '自由項目'],
                ], ['path' => ['id' => $pay], 'idem' => 'refund-10023-1', 'body' => ['amount_jpy' => 5500, 'method' => 'crypto',
                    'crypto' => ['currency' => 'BTC', 'amount' => '0.00037811', 'to_address' => 'bc1q9h7garjr4kxsd7jg0v5u3pc8yq6r2gfh0n5ewx'], 'memo' => 'サイズ違いのため返品'],
                    'sdk' => ['refunds.create', ['{id}', '{body}', '{idem}'], 'refund']], [201, 'Refund'], ['payment_not_refundable', 'refund_exceeds_payment']),
                self::endpoint('refunds.retrieve', 'GET', '/v1/refunds/{id}', '返金記録を取得', '1件を取得します。', [],
                    ['path' => ['id' => 'RF-0007'], 'sdk' => ['refunds.retrieve', ['{id}'], 'refund']], [200, 'Refund']),
                self::endpoint('refunds.list', 'GET', '/v1/refunds', '返金記録の一覧', '新しい順に返します。', [...$page,
                    ['payment', 'string', false, '決済 ID で絞り込み'], ['status', 'enum', false, 'pending / succeeded / canceled'], ['method', 'enum', false, 'crypto / cash / bank_transfer / other'],
                ], ['query' => ['payment' => $pay], 'sdk' => ['refunds.all', ['{query}'], 'refunds']], [200, 'list:Refund|/v1/refunds'], in: 'query'),
                self::endpoint('refunds.for_payment', 'GET', '/v1/payments/{id}/refunds', '決済ごとの返金記録', '1件の決済の返金記録をすべて返します。', [],
                    ['path' => ['id' => $pay], 'sdk' => ['refunds.forPayment', ['{id}'], 'refunds']], [200, 'list:Refund|/v1/payments/'.$pay.'/refunds']),
                self::endpoint('refunds.update', 'POST', '/v1/refunds/{id}', '返金記録を更新', '指定した項目だけ変えます。返金方法（method）は変えられません。変えるときは取り消して記録し直してください。取り消した記録は変更できません（<code>refund_canceled</code>）。', [
                    ['status', 'enum', false, 'pending / succeeded'], ['amount_jpy', 'integer', false, '返金額'], ['crypto', 'object', false, 'currency, amount, to_address, tx_hash'],
                    ['reason', 'enum', false, '理由'], ['memo', 'string', false, '社内メモ'], ['refunded_at', 'date', false, '返金した日'],
                    ['notify_customer', 'boolean', false, 'お客様への通知を希望'], ['metadata', 'object', false, '自由項目'],
                ], ['path' => ['id' => 'RF-0007'], 'body' => ['status' => 'succeeded', 'refunded_at' => '2026-12-09'], 'sdk' => ['refunds.update', ['{id}', '{body}'], 'refund']], [200, 'Refund'], ['refund_canceled']),
                self::endpoint('refunds.cancel', 'POST', '/v1/refunds/{id}/cancel', '返金記録を取り消す', '記録を取り消します（送金は取り消せません）。', [
                    ['cancellation_reason', 'string', true, '取り消す理由（255文字まで）'],
                ], ['path' => ['id' => 'RF-0007'], 'body' => ['cancellation_reason' => '記録の誤り（金額違い）'], 'sdk' => ['refunds.cancel', ['{id}', '記録の誤り（金額違い）'], 'refund']], [200, 'Refund@canceled'], ['refund_canceled']),
            ]],

            ['title' => '決済リンク', 'items' => [
                self::object('payment_link', 'PaymentLink オブジェクト', 'PaymentLink', 'メールや SNS で送れる決済 URL です。管理画面の「メールリンク決済」と同じものです。オンライン決済の契約と、受付通貨の受取ウォレットが必要です（テストキーでは不要）。', [
                    ['id', 'string', 'plink_ で始まる ID'], ['number', 'string', '管理画面の番号'], ['url', 'string', 'お客様に送る URL'],
                    ['status', 'enum', 'active / paying（支払い中）/ completed / expired / deactivated'],
                    ['amount_jpy', 'integer', '金額（円）'], ['description', 'string', '内容（お客様に表示）'],
                    ['reusable', 'boolean', 'true なら何度でも支払える'], ['completed_count', 'integer', '完了した支払いの数'],
                    ['customer_email · customer_name · honorific', 'string', '送付先・メールの宛名・敬称（様 / 御中）'], ['locale', 'enum', 'メールと支払いページの言語（ja / en）'],
                    ['message', 'string', 'メールに添えるメッセージ'], ['expires_at · sent_at', 'datetime', '有効期限・メール送付日時'],
                    ['payments', 'array', 'このリンクからの決済（1件取得のときだけ）'],
                ], 'PaymentLink'),
                self::endpoint('payment_links.create', 'POST', '/v1/payment_links', '決済リンクを作成', 'customer_email を指定すると、本番ではリンクをメールで送ります。', [
                    ['amount_jpy', 'integer', true, '1〜10,000,000'], ['description', 'string', true, '100文字まで'],
                    ['reusable', 'boolean', false, '既定 false（1回限り）'], ['expires_at', 'datetime', false, '有効期限（未来、作成から30日以内）。既定は7日後'],
                    ['customer_email', 'string', false, '送付先'], ['customer_name', 'string', false, 'メールの宛名（100文字まで）。省略すると「お客様」'],
                    ['honorific', 'enum', false, '様 / 御中（既定 様）'], ['locale', 'enum', false, 'メールと支払いページの言語。ja / en（既定 ja）'], ['message', 'string', false, 'メールに添えるメッセージ（1,000文字まで）'], ['metadata', 'object', false, '自由項目'],
                ], ['idem' => 'lesson-2026-12-hanako', 'body' => ['amount_jpy' => 12000, 'description' => '12月分 レッスン料', 'customer_email' => 'hanako@example.com',
                    'customer_name' => '山田 花子', 'message' => 'いつもありがとうございます。'], 'sdk' => ['paymentLinks.create', ['{body}', '{idem}'], 'link']],
                    [201, 'PaymentLink'], ['online_not_enabled', 'initial_fee_unpaid', 'wallet_not_registered']),
                self::endpoint('payment_links.retrieve', 'GET', '/v1/payment_links/{id}', '決済リンクを取得', 'このリンクからの決済（<code>payments</code>）も返します。', [],
                    ['path' => ['id' => 'plink_8Hk2Vb6QnR1sTq4xLm2C'], 'sdk' => ['paymentLinks.retrieve', ['{id}'], 'link']], [200, 'PaymentLink']),
                self::endpoint('payment_links.list', 'GET', '/v1/payment_links', '決済リンクの一覧', '新しい順に返します。', $page,
                    ['query' => ['limit' => 20], 'sdk' => ['paymentLinks.all', ['{query}'], 'links']], [200, 'list:PaymentLink|/v1/payment_links'], in: 'query'),
                self::endpoint('payment_links.deactivate', 'POST', '/v1/payment_links/{id}/deactivate', '決済リンクを無効にする', 'これ以降、お客様は支払えなくなります。', [],
                    ['path' => ['id' => 'plink_8Hk2Vb6QnR1sTq4xLm2C'], 'sdk' => ['paymentLinks.deactivate', ['{id}'], 'link']], [200, 'PaymentLink@deactivated']),
            ]],

            ['title' => '請求書', 'items' => [
                self::object('invoice', 'Invoice オブジェクト', 'Invoice', '下書き（draft）→ 確定（open。番号と支払いページが付く）→ 支払い済み（paid）／無効（void）の順に進みます。印刷・PDF 保存は <code>hosted_invoice_url</code> のページから行えます。テストキーでは番号が TEST- で始まり、メールは送りません。', [
                    ['id', 'string', 'inv_ で始まる ID'], ['number', 'string', '請求書番号（確定後）'], ['status', 'enum', 'draft / open / paid / void'],
                    ['past_due', 'boolean', '支払期限を過ぎた未払い'], ['title', 'string', '件名'],
                    ['customer', 'object', 'name, honorific（御中 / 様）, contact, email, address, locale（メールと請求書ページの言語 ja / en）'],
                    ['lines', 'array', 'description, quantity, unit_amount_jpy, tax_rate（"10" / "8" / "0"）'],
                    ['prices_include_tax', 'boolean', '単価が税込か'], ['subtotal_jpy · tax · total_jpy', 'integer', '小計・税率ごとの税額（rate, base_jpy, tax_jpy）・合計'],
                    ['issued_on · due_date', 'date', '発行日・支払期限'], ['hosted_invoice_url', 'string', '請求書・支払いページ（void では null）'],
                    ['payment', 'string', '支払った決済の ID'], ['notes · registration_number', 'string', '備考・適格請求書の登録番号'],
                    ['sent_at · voided_at', 'datetime', '送付・無効化の日時'],
                ], 'Invoice'),
                self::endpoint('invoices.create', 'POST', '/v1/invoices', '請求書を作成', '下書きを作ります。<code>send: true</code> を付けると、確定してメールで送るところまで行います。合計は1円〜10,000,000円にしてください。', [
                    ['customer.name · customer.email', 'string', true, '宛名（100文字まで）・送付先'], ['customer.honorific', 'enum', false, '御中 / 様（既定 御中）'],
                    ['customer.contact · customer.address', 'string', false, '担当者（60文字）・住所（200文字）'], ['customer.locale', 'enum', false, 'メールと請求書ページの言語。ja / en（既定 ja）'],
                    ['lines', 'array', true, '1〜20行。description（100文字）, quantity（1〜99,999）, unit_amount_jpy, tax_rate'],
                    ['due_date', 'date', true, '支払期限（YYYY-MM-DD、今日以降）'], ['title', 'string', false, '件名（既定「請求書」）'],
                    ['prices_include_tax', 'boolean', false, '既定 false（税抜）'], ['issued_on', 'date', false, '発行日'],
                    ['registration_number', 'string', false, 'T と13桁の数字'], ['notes', 'string', false, '1,000文字まで'],
                    ['send', 'boolean', false, 'true なら作成と同時に確定・送付'], ['metadata', 'object', false, '自由項目'],
                ], ['idem' => 'invoice-2026-12-sample', 'body' => [
                    'customer' => ['name' => '株式会社サンプル', 'email' => 'billing@example.co.jp', 'contact' => '経理部 佐藤様'],
                    'lines' => [['description' => 'Web制作（12月分）', 'quantity' => 1, 'unit_amount_jpy' => 100000, 'tax_rate' => '10'], ['description' => '保守費', 'quantity' => 2, 'unit_amount_jpy' => 5000, 'tax_rate' => '10']],
                    'due_date' => '2026-12-31', 'registration_number' => 'T1234567890123', 'send' => true,
                ], 'sdk' => ['invoices.create', ['{body}', '{idem}'], 'invoice']], [201, 'Invoice'], ['online_not_enabled', 'initial_fee_unpaid', 'parameter_invalid']),
                self::endpoint('invoices.retrieve', 'GET', '/v1/invoices/{id}', '請求書を取得', '1件を取得します。', [],
                    ['path' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd'], 'sdk' => ['invoices.retrieve', ['{id}'], 'invoice']], [200, 'Invoice']),
                self::endpoint('invoices.list', 'GET', '/v1/invoices', '請求書の一覧', '新しい順に返します。', [...$page, ['status', 'enum', false, 'draft / open / paid / void']],
                    ['query' => ['status' => 'open'], 'sdk' => ['invoices.all', ['{query}'], 'invoices']], [200, 'list:Invoice|/v1/invoices'], in: 'query'),
                self::endpoint('invoices.update', 'POST', '/v1/invoices/{id}', '下書きを変更', '指定した項目だけ変えます（<code>lines</code> は全体を置き換え）。確定した請求書は <code>422 invoice_not_draft</code>。', [
                    ['customer', 'object', false, '宛先'], ['lines', 'array', false, '明細（全体を置き換え）'], ['due_date · issued_on', 'date', false, '支払期限・発行日'],
                    ['title · notes · registration_number', 'string', false, '件名・備考・登録番号'], ['prices_include_tax', 'boolean', false, '単価が税込か'], ['metadata', 'object', false, '自由項目'],
                ], ['path' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd'], 'body' => ['due_date' => '2027-01-15', 'notes' => '1月15日までにお支払いください。'], 'sdk' => ['invoices.update', ['{id}', '{body}'], 'invoice']], [200, 'Invoice@draft'], ['invoice_not_draft']),
                self::endpoint('invoices.delete', 'DELETE', '/v1/invoices/{id}', '下書きを削除', '下書きだけ削除できます。', [],
                    ['path' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd'], 'sdk' => ['invoices.delete', ['{id}'], 'deleted']], [200, 'Deleted@invoice'], ['invoice_not_draft']),
                self::endpoint('invoices.finalize', 'POST', '/v1/invoices/{id}/finalize', '請求書を確定', '番号と支払いページを付けます。メールは送りません。支払期限を過ぎていると <code>422 invoice_past_due</code>。', [],
                    ['path' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd'], 'sdk' => ['invoices.finalize', ['{id}'], 'invoice']], [200, 'Invoice'], ['invoice_not_draft', 'invoice_past_due', 'initial_fee_unpaid']),
                self::endpoint('invoices.send', 'POST', '/v1/invoices/{id}/send', '請求書を送付', 'メールで送ります。下書きなら確定してから送ります。再送もできます。', [],
                    ['path' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd'], 'sdk' => ['invoices.send', ['{id}'], 'invoice']], [200, 'Invoice'], ['invoice_not_open']),
                self::endpoint('invoices.void', 'POST', '/v1/invoices/{id}/void', '請求書を無効にする', '確定済み・未払いの請求書を無効にします。', [],
                    ['path' => ['id' => 'inv_7Qm2Lx9TzK4wHc3Np6Vd'], 'sdk' => ['invoices.void', ['{id}'], 'invoice']], [200, 'Invoice@void'], ['invoice_not_open']),
            ]],

            ['title' => 'Webhook・イベント', 'items' => [
                self::object('webhook_endpoint', 'WebhookEndpoint オブジェクト', 'WebhookEndpoint', '通知の送信先です。https の公開 URL だけ登録できます。本番・テストそれぞれ5件まで。キーと同じモードの送信先だけが対象です。', [
                    ['id', 'string', 'we_ で始まる ID'], ['url', 'string', '送信先 URL'], ['enabled_events', 'array', '受け取るイベント（["*"] はすべて）'],
                    ['status', 'enum', 'enabled / disabled'], ['disabled_reason', 'enum', 'manual / failing（5日間失敗が続くと自動で停止）'],
                    ['failing_since', 'datetime', '失敗が続いている起点'], ['previous_secret_expires_at', 'datetime', '旧署名鍵が使える期限（再発行から24時間）'],
                    ['secret', 'string', '署名鍵 whsec_…（作成・再発行の応答にだけ含まれます）'],
                ], 'WebhookEndpoint'),
                self::endpoint('webhook_endpoints.create', 'POST', '/v1/webhook_endpoints', '送信先を作成', '応答の <code>secret</code> を受信側に設定してください。あとから取り出すことはできません。', [
                    ['url', 'string', true, 'https の URL'], ['enabled_events', 'array', true, 'イベントの種類。["*"] ですべて'], ['description', 'string', false, '説明'],
                ], ['body' => ['url' => 'https://shop.example.com/webhooks/minapay', 'enabled_events' => ['payment.confirmed', 'payment.overpaid', 'payment.expired'], 'description' => '本番の受注システム'],
                    'sdk' => ['webhookEndpoints.create', ['{body}'], 'endpoint']], [201, 'WebhookEndpoint'], ['webhook_endpoint_limit', 'online_not_enabled', 'initial_fee_unpaid', 'parameter_invalid']),
                self::endpoint('webhook_endpoints.retrieve', 'GET', '/v1/webhook_endpoints/{id}', '送信先を取得', '1件を取得します。', [],
                    ['path' => ['id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'sdk' => ['webhookEndpoints.retrieve', ['{id}'], 'endpoint']], [200, 'WebhookEndpoint@plain']),
                self::endpoint('webhook_endpoints.list', 'GET', '/v1/webhook_endpoints', '送信先の一覧', 'このモードの送信先をすべて返します。', [],
                    ['sdk' => ['webhookEndpoints.all', [], 'endpoints']], [200, 'list:WebhookEndpoint@plain|/v1/webhook_endpoints']),
                self::endpoint('webhook_endpoints.update', 'POST', '/v1/webhook_endpoints/{id}', '送信先を変更', '<code>disabled: true</code> で停止、<code>false</code> で再開します。', [
                    ['url', 'string', false, 'https の URL'], ['enabled_events', 'array', false, 'イベントの種類'], ['description', 'string', false, '説明'], ['disabled', 'boolean', false, '停止・再開'],
                ], ['path' => ['id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'body' => ['enabled_events' => ['*']], 'sdk' => ['webhookEndpoints.update', ['{id}', '{body}'], 'endpoint']], [200, 'WebhookEndpoint@plain']),
                self::endpoint('webhook_endpoints.rotate', 'POST', '/v1/webhook_endpoints/{id}/rotate_secret', '署名鍵を再発行', '新しい <code>secret</code> を返します。旧鍵も24時間は署名に使われるので、その間に受信側を切り替えてください。', [],
                    ['path' => ['id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'sdk' => ['webhookEndpoints.rotateSecret', ['{id}'], 'endpoint']], [200, 'WebhookEndpoint']),
                self::endpoint('webhook_endpoints.delete', 'DELETE', '/v1/webhook_endpoints/{id}', '送信先を削除', '以後、この送信先には送りません。', [],
                    ['path' => ['id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'sdk' => ['webhookEndpoints.delete', ['{id}'], 'deleted']], [200, 'Deleted@webhook_endpoint']),
                self::endpoint('webhook_endpoints.deliveries', 'GET', '/v1/webhook_endpoints/{id}/deliveries', '送信履歴', '新しい順に返します。送った本文・相手の応答本文は保存しません。', [
                    ['limit', 'integer', false, '1〜100（既定 20）'], ['status', 'enum', false, 'pending / succeeded / failed'],
                ], ['path' => ['id' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'query' => ['status' => 'failed'], 'sdk' => ['webhookEndpoints.deliveries', ['{id}', '{query}'], 'deliveries']],
                    [200, 'list:WebhookDelivery|/v1/webhook_endpoints/we_5Kd8Rt2YpN3vXa7Qm1Lc/deliveries'], in: 'query'),
                self::object('event', 'Event オブジェクト', 'Event', '状態の変化です。Webhook で送るのと同じ内容で、API でも直近30日分を取得できます。<code>data.object</code> は payment.* なら Payment、refund.* なら Refund、invoice.* なら Invoice です。', [
                    ['id', 'string', 'evt_ で始まる ID（重複を除くのに使ってください）'], ['type', 'enum', '下の「イベントの種類」'],
                    ['api_version', 'string', '本文の形の版'], ['created', 'datetime', '発生日時'], ['data.object', 'object', '変化した後のオブジェクト'],
                ], 'Event', events: true),
                self::endpoint('events.list', 'GET', '/v1/events', 'イベントの一覧', '直近30日分を新しい順に返します。Webhook を受け取れなかったときの確認に使えます。', [...$page, ['type', 'string', false, 'イベントの種類で絞り込み']],
                    ['query' => ['type' => 'payment.confirmed'], 'sdk' => ['events.all', ['{query}'], 'events']], [200, 'list:Event|/v1/events'], in: 'query'),
                self::endpoint('events.retrieve', 'GET', '/v1/events/{id}', 'イベントを取得', '1件を取得します。', [],
                    ['path' => ['id' => 'evt_6Tz1Hk8QwM2rBv4Nc9Xp3Ka'], 'sdk' => ['events.retrieve', ['{id}'], 'event']], [200, 'Event']),
                self::endpoint('events.redeliver', 'POST', '/v1/events/{id}/redeliver', 'イベントを再送', 'そのイベントを送った送信先に、今すぐもう一度送ります。受信側の不具合を直した後の確認に使えます。結果は送信履歴と同じ形です。一度も送っていないイベントは <code>422 invalid_state</code>。', [
                    ['endpoint', 'string', false, '送信先を1つに絞る（we_…）'],
                ], ['path' => ['id' => 'evt_6Tz1Hk8QwM2rBv4Nc9Xp3Ka'], 'body' => ['endpoint' => 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'sdk' => ['events.redeliver', ['{id}', 'we_5Kd8Rt2YpN3vXa7Qm1Lc'], 'deliveries']],
                    [200, 'list:WebhookDelivery|/v1/events/evt_6Tz1Hk8QwM2rBv4Nc9Xp3Ka/redeliver']),
            ]],

            ['title' => 'レート・集計・アカウント', 'items' => [
                self::endpoint('rates', 'GET', '/v1/rates', '参考レート', '受け付けている通貨の今の参考レートです。複数の取引所の平均で、<code>sources</code> は使った取得元です。出せない通貨は <code>null</code>。決済の適用レートは、通貨を選んだ時点のレートで決まります。', [],
                    ['sdk' => ['rates', [], 'rates']], [200, 'RateSet']),
                self::endpoint('quote', 'GET', '/v1/quote', '見積もり', '決済を作らずに、利用料と通貨ごとの数量の目安を返します。商品ページやカートで「BTC で約 0.0004」と出すときに使えます。レートを取得できない通貨は <code>null</code> です。', [
                    ['amount_jpy', 'integer', true, '金額（円）。1〜10,000,000'], ['platform_fee_payer', 'enum', false, 'merchant / customer'],
                ], ['query' => ['amount_jpy' => 5500], 'sdk' => ['quote', [5500], 'quote']], [200, 'Quote'], ['parameter_invalid'], in: 'query'),
                self::endpoint('reports.summary', 'GET', '/v1/reports/summary', '売上集計', '完了した決済（confirmed / overpaid）を完了日（日本時間）で集計します。<code>received</code> は通貨ごとの受取数量、<code>refunds</code> は期間中の返金記録（取消を除く）です。', [
                    ['from', 'date', true, '開始日（YYYY-MM-DD）'], ['to', 'date', true, '終了日（最大366日）'], ['group_by', 'enum', false, 'none / day / currency（既定 none）'],
                ], ['query' => ['from' => '2026-12-01', 'to' => '2026-12-31', 'group_by' => 'day'], 'sdk' => ['summary', ['2026-12-01', '2026-12-31', 'day'], 'summary']], [200, 'ReportSummary'], in: 'query'),
                self::endpoint('account', 'GET', '/v1/account', 'アカウント', '加盟店の情報です（読み取りのみ）。<code>currencies</code> は今受け付けられる通貨（本番は受取ウォレットを登録したもの）です。', [],
                    ['sdk' => ['account', [], 'account']], [200, 'Account']),
            ]],

            ['title' => 'テスト', 'items' => [
                self::endpoint('test.payments', 'POST', '/v1/test/payments/{id}/{action}', 'テスト操作', 'チェーン上の動きを再現します（テストキー・テストの決済だけ）。本番キーでは <code>400 livemode_not_allowed</code>、その状態でできない操作は <code>422 invalid_state</code>。<br><b>detect</b>：送金が届く（amount で数量を指定。足りなければ underpaid、多ければ overpaid）／<b>confirm</b>：必要な承認数に到達／<b>expire</b>：今すぐ期限切れ／<b>delay</b>：承認の遅延を通知（detected のときだけ）／<b>fail</b>：届いた送金がチェーン上で無効になる（detected・underpaid のときだけ。failed になります）', [
                    ['action', 'enum', true, 'detect / confirm / expire / delay / fail（パスの一部）'], ['amount', 'string', false, 'detect で届く数量（省略すると不足分ちょうど）'],
                ], ['path' => ['id' => $pay, 'action' => 'confirm'], 'body' => [], 'sdk' => ['testPayment', ['{id}', 'confirm'], 'payment']], [200, 'Payment@confirmed'], ['livemode_not_allowed', 'invalid_state']),
            ]],
        ];
    }

    /** Old page addresses (/docs/api/payments …) now point into the single page. */
    public const LEGACY = [
        'overview' => 'intro', 'auth' => 'auth', 'errors' => 'errors', 'payments' => 'payment', 'refunds' => 'refund',
        'links' => 'payment_link', 'rates' => 'rates', 'webhooks' => 'webhooks', 'sandbox' => 'testing',
    ];

    public static function events(): array
    {
        return WebhookEndpoint::EVENTS;
    }

    public static function json(mixed $v): string
    {
        return json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function guide(string $id, string $nav, string $title, array $aside = []): array
    {
        return ['kind' => 'guide', 'id' => $id, 'nav' => $nav, 'title' => $title, 'view' => 'docs.api.guides.'.$id, 'aside' => $aside];
    }

    private static function object(string $id, string $title, string $schema, string $desc, array $fields, string $example, ?string $note = null, bool $events = false): array
    {
        return ['kind' => 'object', 'id' => $id, 'nav' => $title, 'title' => $title, 'schema' => $schema, 'desc' => $desc, 'fields' => $fields,
            'example' => $example, 'note' => $note, 'events' => $events];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: bool, 3: string}>  $params
     * @param  array{path?: array, query?: array, body?: array, idem?: string, sdk: array}  $sample
     * @param  array{0: int, 1: ?string}  $response
     */
    private static function endpoint(string $id, string $method, string $path, string $title, string $desc, array $params, array $sample, array $response,
        array $errors = [], ?string $note = null, string $in = 'body'): array
    {
        return ['kind' => 'endpoint', 'id' => $id, 'nav' => $title, 'title' => $title, 'method' => $method, 'path' => $path, 'desc' => $desc,
            'params' => $params, 'in' => $in, 'sample' => ['method' => $method, 'route' => $path] + $sample, 'response' => $response, 'errors' => $errors, 'note' => $note];
    }
}
