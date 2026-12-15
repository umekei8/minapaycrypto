<?php

namespace Plugin\MinaPay\Service;

use Plugin\MinaPay\Repository\ConfigRepository;

/** A small client for the MinaPay Crypto API v1 (curl), and the webhook check. */
class Api
{
    public const PRODUCTION = 'https://api.minapay-crypto.com';

    public const STAGING = 'https://staging.minapay-crypto.com/api';

    public const VERSION = '1.0.0';

    private ConfigRepository $configs;

    public function __construct(ConfigRepository $configs)
    {
        $this->configs = $configs;
    }

    public function base(): string
    {
        // MINAPAY_API_BASE (environment) is for local tests only.
        $env = getenv('MINAPAY_API_BASE');
        if ($env) {
            return rtrim($env, '/');
        }

        return $this->configs->get()->getEnvironment() === 'staging' ? self::STAGING : self::PRODUCTION;
    }

    /**
     * @throws ApiException
     */
    public function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null, ?string $key = null): array
    {
        $key = $key ?? (string) $this->configs->get()->getSecretKey();
        $headers = ['Authorization: Bearer '.$key, 'Accept: application/json', 'User-Agent: minapay-eccube/'.self::VERSION];
        $payload = null;
        if ($method !== 'GET') {
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Idempotency-Key: '.($idempotencyKey ?: bin2hex(random_bytes(16)));
            $payload = json_encode($body ?: new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $status = 0;
        $res = false;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $ch = curl_init($this->base().$path);
            curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
            $res = curl_exec($ch);
            $status = $res === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($status !== 0 && $status !== 429 && $status < 500) {
                break;
            }
            if ($attempt < 2) {
                usleep(500000 * (2 ** $attempt));
            }
        }
        if ($res === false) {
            throw new ApiException('みなペイ Crypto に接続できませんでした。', 0);
        }
        $data = json_decode((string) $res, true);
        if ($status >= 200 && $status < 300 && is_array($data)) {
            return $data;
        }
        throw new ApiException(is_array($data) && isset($data['error']['message']) ? $data['error']['message'] : 'HTTP '.$status, $status);
    }

    /**
     * Header "t=<unix>,v1=<hex>[,v1=<hex>]", v1 = HMAC-SHA256("<t>.<raw body>", whsec_…).
     *
     * @return array|null the event, or null when the signature does not match or is older than 5 minutes
     */
    public static function verifyWebhook(string $payload, string $header, string $secret, ?int $now = null): ?array
    {
        $t = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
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
        if ($t === null || ! $sigs || $secret === '' || abs(($now ?? time()) - $t) > 300) {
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
