<?php

defined('ABSPATH') || exit;

/** A small client for the MinaPay Crypto API v1 over wp_remote_request, and the webhook check. */
class MinaPay_API
{
    const PRODUCTION = 'https://api.minapay-crypto.com';

    const STAGING = 'https://staging.minapay-crypto.com/api';

    /** @var string */
    private $key;

    /** @var string */
    private $base;

    public function __construct($key, $base)
    {
        $this->key = (string) $key;
        $this->base = rtrim((string) $base, '/');
    }

    /**
     * @return array decoded JSON
     *
     * @throws Exception with the API's message (code = HTTP status)
     */
    public function request($method, $path, $body = null, $idempotency_key = null)
    {
        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer '.$this->key,
                'Accept' => 'application/json',
                'User-Agent' => 'minapay-woocommerce/'.MINAPAY_WC_VERSION.' WordPress/'.get_bloginfo('version'),
            ],
        ];
        if ($method !== 'GET') {
            $args['headers']['Content-Type'] = 'application/json';
            $args['headers']['Idempotency-Key'] = $idempotency_key ?: wp_generate_password(32, false);
            $args['body'] = wp_json_encode($body ?: new stdClass);
        }
        $res = null;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $res = wp_remote_request($this->base.$path, $args);
            $status = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
            if ($status !== 0 && $status !== 429 && $status < 500) {
                break;
            }
            if ($attempt < 2) {
                usleep((int) (500000 * (2 ** $attempt)));
            }
        }
        if (is_wp_error($res)) {
            throw new Exception('みなペイ Crypto に接続できませんでした：'.$res->get_error_message(), 0);
        }
        $status = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        if ($status >= 200 && $status < 300 && is_array($data)) {
            return $data;
        }
        $message = is_array($data) && isset($data['error']['message']) ? $data['error']['message'] : 'HTTP '.$status;
        throw new Exception($message, $status);
    }

    /**
     * Checks a webhook: header "t=<unix>,v1=<hex>[,v1=<hex>]", v1 = HMAC-SHA256("<t>.<raw body>", whsec_…).
     *
     * @return array|null the event, or null when the signature does not match or is older than 5 minutes
     */
    public static function verify_webhook($payload, $header, $secret, $now = null)
    {
        $t = null;
        $sigs = [];
        foreach (explode(',', (string) $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't' && ctype_digit($kv[1])) {
                $t = (int) $kv[1];
            } elseif ($kv[0] === 'v1') {
                $sigs[] = $kv[1];
            }
        }
        if ($t === null || ! $sigs || $secret === '' || abs(($now ?: time()) - $t) > 300) {
            return null;
        }
        $expected = hash_hmac('sha256', $t.'.'.$payload, $secret);
        foreach ($sigs as $sig) {
            if (hash_equals($expected, $sig)) {
                $event = json_decode($payload, true);

                return is_array($event) && ($event['object'] ?? null) === 'event' ? $event : null;
            }
        }

        return null;
    }
}
