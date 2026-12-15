<?php

defined('ABSPATH') || exit;

/**
 * Payment gateway: the order is placed as "pending", the customer pays on the MinaPay Crypto
 * payment page (checkout_url), and the order follows the payment through signed webhooks
 * (and a status check when the customer comes back to the thank-you page).
 */
class WC_Gateway_MinaPay extends WC_Payment_Gateway
{
    /** Payment states that still accept money. */
    const OPEN = ['requires_currency', 'awaiting_payment', 'detected', 'underpaid'];

    public function __construct()
    {
        $this->id = 'minapay';
        $this->method_title = 'みなペイ Crypto';
        $this->method_description = '暗号資産（BTC / ETH / SOL / XRP / JPYC）で円建ての支払いを受け付けます。お客様はみなペイ Crypto の決済ページで支払い、確定すると注文が「処理中」になります。';
        $this->has_fields = false;
        $this->supports = ['products'];
        $this->icon = plugins_url('assets/minapay.png', MINAPAY_WC_FILE);

        $this->init_form_fields();
        $this->init_settings();
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled = $this->get_option('enabled');

        add_action('woocommerce_update_options_payment_gateways_'.$this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_api_wc_gateway_minapay', [$this, 'handle_webhook']);
        add_action('woocommerce_thankyou_'.$this->id, [$this, 'sync_on_return']);
    }

    public function init_form_fields()
    {
        $hook = WC()->api_request_url('WC_Gateway_MinaPay');
        $this->form_fields = [
            'enabled' => ['title' => '有効にする', 'type' => 'checkbox', 'label' => 'みなペイ Crypto の支払いを受け付ける', 'default' => 'no'],
            'title' => ['title' => '支払い方法の名前', 'type' => 'text', 'default' => '暗号資産で支払う（みなペイ Crypto）'],
            'description' => ['title' => '説明', 'type' => 'textarea',
                'default' => 'BTC・ETH・SOL・XRP・JPYC で支払えます。次の画面で通貨を選び、表示された数量をお使いのウォレットから送金してください。'],
            'environment' => ['title' => '接続先', 'type' => 'select', 'default' => 'production',
                'options' => ['production' => '本番（api.minapay-crypto.com）', 'staging' => 'ステージング（テスト用）']],
            'secret_key' => ['title' => 'シークレットキー', 'type' => 'password',
                'description' => '加盟店管理画面「API・開発者」で発行した sk_live_…（テストは sk_test_…）。'],
            'webhook_secret' => ['title' => 'Webhook 署名鍵', 'type' => 'password',
                'description' => '加盟店管理画面で、送信先 URL に <code>'.esc_html($hook).'</code> を登録し、表示された whsec_… を入力してください。イベントは「すべて」で構いません。'],
            'debug' => ['title' => 'ログ', 'type' => 'checkbox', 'label' => 'WooCommerce → ステータス → ログ に記録する（キーや本文は記録しません）', 'default' => 'no'],
        ];
    }

    /** Saves the settings, then checks the key against the API and says what it found. */
    public function process_admin_options()
    {
        $saved = parent::process_admin_options();
        $key = $this->get_option('secret_key');
        if ($key === '') {
            return $saved;
        }
        if (! preg_match('/^sk_(live|test)_/', $key)) {
            WC_Admin_Settings::add_error('シークレットキーは sk_live_ または sk_test_ で始まります。');

            return $saved;
        }
        try {
            $account = $this->api()->request('GET', '/v1/account');
            WC_Admin_Settings::add_message(sprintf('みなペイ Crypto に接続しました：%s（%s、受付通貨 %s）',
                $account['store_name'], $account['livemode'] ? '本番' : 'テスト', implode('・', $account['currencies'] ?: ['なし'])));
            if (! $account['currencies']) {
                WC_Admin_Settings::add_error('受け付けられる通貨がありません。加盟店管理画面で受取ウォレットを登録してください。');
            }
        } catch (Exception $e) {
            WC_Admin_Settings::add_error('みなペイ Crypto に接続できませんでした：'.$e->getMessage());
        }

        return $saved;
    }

    public function is_available()
    {
        if (! parent::is_available() || $this->get_option('secret_key') === '' || get_woocommerce_currency() !== 'JPY') {
            return false;
        }
        $total = WC()->cart ? (float) WC()->cart->get_total('edit') : 0;

        return ! WC()->cart || ($total >= 1 && $total <= 10000000);
    }

    public function api()
    {
        $base = $this->get_option('environment') === 'staging' ? MinaPay_API::STAGING : MinaPay_API::PRODUCTION;

        return new MinaPay_API($this->get_option('secret_key'), apply_filters('minapay_api_base', $base));
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        if ($order->get_currency() !== 'JPY') {
            wc_add_notice('みなペイ Crypto は日本円の注文だけで使えます。', 'error');

            return ['result' => 'failure'];
        }
        $amount = (int) round((float) $order->get_total());
        try {
            $payment = $this->open_payment($order, $amount);
        } catch (Exception $e) {
            $this->log('create failed for order '.$order->get_id().': HTTP '.$e->getCode());
            wc_add_notice('決済を開始できませんでした。時間をおいてもう一度お試しください。（'.$e->getMessage().'）', 'error');

            return ['result' => 'failure'];
        }
        $order->update_meta_data('_minapay_payment_id', $payment['id']);
        $order->update_meta_data('_minapay_livemode', $payment['livemode'] ? 'yes' : 'no');
        $order->set_transaction_id($payment['id']);
        $order->save();

        return ['result' => 'success', 'redirect' => $payment['checkout_url']];
    }

    /** The order's payment while it still accepts money for the same amount; otherwise a new one. */
    private function open_payment(WC_Order $order, $amount)
    {
        $api = $this->api();
        $id = $order->get_meta('_minapay_payment_id');
        $attempt = (int) $order->get_meta('_minapay_attempt');
        if ($id) {
            try {
                $p = $api->request('GET', '/v1/payments/'.rawurlencode($id));
                if (in_array($p['status'], self::OPEN, true) && (int) $p['amount_jpy'] === $amount && ! empty($p['checkout_url'])) {
                    return $p;
                }
                if (in_array($p['status'], ['confirmed', 'overpaid'], true)) {
                    throw new Exception('この注文はすでに支払い済みです。');
                }
            } catch (Exception $e) {
                if ($e->getCode() !== 404) {
                    throw $e;
                }
            }
            $attempt++;
            $order->update_meta_data('_minapay_attempt', $attempt);
        }

        return $api->request('POST', '/v1/payments', [
            'amount_jpy' => $amount,
            'order_id' => (string) $order->get_order_number(),
            'description' => sprintf('%s 注文 #%s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $order->get_order_number()),
            'customer_email' => $order->get_billing_email() ?: null,
            'success_url' => $this->get_return_url($order),
            'cancel_url' => $order->get_cancel_order_url_raw(),
            'metadata' => ['wc_order_id' => (string) $order->get_id(), 'source' => 'woocommerce'],
        ], 'wc-'.$order->get_id().'-'.$amount.'-'.$attempt);
    }

    /** POST …/?wc-api=wc_gateway_minapay: signed events from MinaPay Crypto. */
    public function handle_webhook()
    {
        $payload = file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_MINAPAY_SIGNATURE']) ? wp_unslash($_SERVER['HTTP_MINAPAY_SIGNATURE']) : '';
        $event = MinaPay_API::verify_webhook($payload, $header, $this->get_option('webhook_secret'));
        if (! $event) {
            $this->log('webhook rejected: signature');
            status_header(400);
            exit;
        }
        if (strpos($event['type'], 'payment.') === 0) {
            $payment = $event['data']['object'];
            $order = $this->order_for($payment);
            if ($order) {
                $this->apply($order, $payment);
            }
        }
        status_header(200);
        exit;
    }

    /** The customer came back: check the payment now in case the webhook has not arrived yet. */
    public function sync_on_return($order_id)
    {
        $order = wc_get_order($order_id);
        $id = $order ? $order->get_meta('_minapay_payment_id') : '';
        if (! $id || $order->is_paid()) {
            return;
        }
        try {
            $this->apply($order, $this->api()->request('GET', '/v1/payments/'.rawurlencode($id)));
        } catch (Exception $e) {
            $this->log('sync failed for order '.$order->get_id().': HTTP '.$e->getCode());
        }
    }

    /** The order this payment belongs to: by metadata, and only if the order points back at the same payment. */
    private function order_for(array $payment)
    {
        $order_id = isset($payment['metadata']['wc_order_id']) ? absint($payment['metadata']['wc_order_id']) : 0;
        $order = $order_id ? wc_get_order($order_id) : null;
        if (! $order || $order->get_payment_method() !== $this->id || $order->get_meta('_minapay_payment_id') !== $payment['id']) {
            return null;
        }

        return $order;
    }

    /** Moves the order along with the payment. Each payment status is applied once. */
    public function apply(WC_Order $order, array $payment)
    {
        $status = $payment['status'];
        if ($order->get_meta('_minapay_status') === $status) {
            return;
        }
        $order->update_meta_data('_minapay_status', $status);
        $order->save();
        $what = $payment['currency'] ? sprintf('%s %s', $payment['received_amount'] ?: $payment['crypto_amount'], $payment['currency']) : '';
        $tx = ! empty($payment['transactions'][0]['tx_hash']) ? ' TxID '.$payment['transactions'][0]['tx_hash'] : '';

        switch ($status) {
            case 'confirmed':
            case 'overpaid':
                if (! $order->is_paid()) {
                    $order->payment_complete($payment['id']);
                }
                $order->add_order_note('みなペイ Crypto：支払いが確定しました（'.$what.'）。'.$tx
                    .($status === 'overpaid' ? ' ※過剰入金です。差額の返金は加盟店管理画面の返金記録で対応してください。' : ''));
                break;
            case 'detected':
                if ($order->has_status('pending')) {
                    $order->update_status('on-hold', 'みなペイ Crypto：送金を検知しました（'.$what.'）。承認を待っています。'.$tx);
                }
                break;
            case 'underpaid':
                $note = 'みなペイ Crypto：入金が不足しています（受取 '.$what.'）。期限までお客様の追加送金を待ちます。';
                $order->has_status('pending') ? $order->update_status('on-hold', $note) : $order->add_order_note($note);
                break;
            case 'expired':
            case 'failed':
                if (! $order->is_paid()) {
                    $order->update_status('failed', $status === 'expired'
                        ? 'みなペイ Crypto：支払期限を過ぎました。'.($payment['received_amount'] && $payment['received_amount'] !== '0' ? '一部の入金があります。加盟店管理画面で確認してください。' : '')
                        : 'みなペイ Crypto：送金がチェーン上で無効になりました。');
                }
                break;
            case 'canceled':
                if ($order->has_status(['pending', 'on-hold'])) {
                    $order->update_status('cancelled', 'みなペイ Crypto：決済が取り消されました。');
                }
                break;
        }
    }

    private function log($message)
    {
        if ($this->get_option('debug') === 'yes') {
            wc_get_logger()->info($message, ['source' => 'minapay-crypto']);
        }
    }
}
