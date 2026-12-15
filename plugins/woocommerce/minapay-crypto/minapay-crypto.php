<?php
/**
 * Plugin Name:       みなペイ Crypto for WooCommerce
 * Plugin URI:        https://minapay-crypto.com/
 * Description:       暗号資産（BTC / ETH / SOL / XRP / JPYC）で円建ての支払いを受け付けます。お客様はみなペイ Crypto の決済ページで支払い、確定すると注文が「処理中」になります。
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * Author:            GANECCI
 * License:           GPLv2 or later
 * Text Domain:       minapay-crypto
 */

defined('ABSPATH') || exit;

define('MINAPAY_WC_VERSION', '1.0.0');
define('MINAPAY_WC_FILE', __FILE__);

add_action('plugins_loaded', function () {
    if (! class_exists('WC_Payment_Gateway')) {
        return;
    }
    require_once __DIR__.'/includes/class-minapay-api.php';
    require_once __DIR__.'/includes/class-wc-gateway-minapay.php';

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'WC_Gateway_MinaPay';

        return $gateways;
    });
});

// The checkout block (WooCommerce 8.3+ default checkout) needs the gateway registered as a block payment method.
add_action('woocommerce_blocks_loaded', function () {
    if (! class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
        return;
    }
    require_once __DIR__.'/includes/class-minapay-blocks.php';
    add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
        $registry->register(new MinaPay_Blocks_Support());
    });
});

// Declare compatibility with order tables (HPOS) and the checkout block.
add_action('before_woocommerce_init', function () {
    if (class_exists('Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', MINAPAY_WC_FILE, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', MINAPAY_WC_FILE, true);
    }
});
