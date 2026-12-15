<?php

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Makes the gateway selectable in the checkout block. Payment itself runs through process_payment(). */
final class MinaPay_Blocks_Support extends AbstractPaymentMethodType
{
    protected $name = 'minapay';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_minapay_settings', []);
    }

    public function is_active()
    {
        $gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];

        return isset($gateways['minapay']) && $gateways['minapay']->is_available();
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script('minapay-blocks', plugins_url('assets/blocks.js', MINAPAY_WC_FILE),
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'], MINAPAY_WC_VERSION, true);

        return ['minapay-blocks'];
    }

    public function get_payment_method_data()
    {
        return [
            'title' => $this->get_setting('title', '暗号資産で支払う（みなペイ Crypto）'),
            'description' => $this->get_setting('description', ''),
            'icon' => plugins_url('assets/minapay.png', MINAPAY_WC_FILE),
            'supports' => ['products'],
        ];
    }
}
