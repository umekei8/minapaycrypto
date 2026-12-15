<?php

declare(strict_types=1);

namespace MinaPay;

/**
 * Client for the MinaPay Crypto merchant API v1.
 *
 *   $mp = new \MinaPay\MinaPay('sk_test_…');
 *   $payment = $mp->payments->create(['amount_jpy' => 5500, 'order_id' => '10023']);
 *   header('Location: '.$payment['checkout_url']);
 *
 * Every POST carries an Idempotency-Key (generated when not given), so a request that failed on
 * the network is retried safely. Responses are decoded JSON arrays, exactly as the API returns them.
 */
final class MinaPay
{
    public const VERSION = '1.0.0';

    public const DEFAULT_BASE = 'https://api.minapay-crypto.com';

    public readonly Payments $payments;

    public readonly Refunds $refunds;

    public readonly PaymentLinks $paymentLinks;

    public readonly Invoices $invoices;

    public readonly WebhookEndpoints $webhookEndpoints;

    public readonly Events $events;

    private string $base;

    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{0:int,1:array<string,string>,2:string} */
    private $transport;

    /**
     * @param array{base_url?: string, timeout?: int, max_retries?: int, transport?: callable} $options
     *        base_url: e.g. https://staging.minapay-crypto.com/api for staging (the part before /v1).
     */
    public function __construct(private readonly string $apiKey, array $options = [])
    {
        if (! preg_match('/^sk_(live|test)_/', $apiKey)) {
            throw new \InvalidArgumentException('API key must start with sk_live_ or sk_test_.');
        }
        $this->base = rtrim($options['base_url'] ?? self::DEFAULT_BASE, '/');
        $this->timeout = $options['timeout'] ?? 30;
        $this->maxRetries = $options['max_retries'] ?? 2;
        $this->transport = $options['transport'] ?? null;
        $this->payments = new Payments($this);
        $this->refunds = new Refunds($this);
        $this->paymentLinks = new PaymentLinks($this);
        $this->invoices = new Invoices($this);
        $this->webhookEndpoints = new WebhookEndpoints($this);
        $this->events = new Events($this);
    }

    private int $timeout;

    private int $maxRetries;

    public function isLivemode(): bool
    {
        return str_starts_with($this->apiKey, 'sk_live_');
    }

    /** GET /v1/rates */
    public function rates(): array
    {
        return $this->request('GET', '/v1/rates');
    }

    /** GET /v1/quote: the fee and the amount per currency before a payment exists. */
    public function quote(int $amountJpy, ?string $platformFeePayer = null): array
    {
        return $this->request('GET', '/v1/quote', array_filter(['amount_jpy' => $amountJpy, 'platform_fee_payer' => $platformFeePayer]));
    }

    /** GET /v1/reports/summary (dates are Y-m-d in Japan time). */
    public function summary(string $from, string $to, string $groupBy = 'none'): array
    {
        return $this->request('GET', '/v1/reports/summary', ['from' => $from, 'to' => $to, 'group_by' => $groupBy]);
    }

    /** GET /v1/account */
    public function account(): array
    {
        return $this->request('GET', '/v1/account');
    }

    /** POST /v1/test/payments/{id}/{action} (test keys only): detect, confirm, expire, delay. */
    public function testPayment(string $id, string $action, ?string $amount = null): array
    {
        return $this->request('POST', '/v1/test/payments/'.rawurlencode($id).'/'.rawurlencode($action), [], $amount === null ? [] : ['amount' => $amount]);
    }

    /**
     * Sends one request and returns the decoded body. GET parameters go in $query; POST bodies in $body.
     *
     * @param array{idempotency_key?: string, raw?: bool} $opts raw: return the body as a string (QR SVG)
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, array $opts = []): array|string
    {
        $url = $this->base.$path.($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $headers = [
            'Authorization' => 'Bearer '.$this->apiKey,
            'Accept' => ($opts['raw'] ?? false) ? '*/*' : 'application/json',
            'User-Agent' => 'minapay-php/'.self::VERSION.' PHP/'.PHP_VERSION,
        ];
        $payload = null;
        if ($method !== 'GET') {
            $headers['Content-Type'] = 'application/json';
            $headers['Idempotency-Key'] = $opts['idempotency_key'] ?? bin2hex(random_bytes(16));
            $payload = json_encode((object) ($body ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        for ($attempt = 0; ; $attempt++) {
            try {
                [$status, $resHeaders, $resBody] = $this->send($method, $url, $headers, $payload);
            } catch (ConnectionException $e) {
                if ($attempt >= $this->maxRetries) {
                    throw $e;
                }
                usleep($this->backoff($attempt, null));

                continue;
            }
            if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                usleep($this->backoff($attempt, $resHeaders['retry-after'] ?? null));

                continue;
            }
            break;
        }

        if ($status >= 200 && $status < 300 && ($opts['raw'] ?? false)) {
            return $resBody;
        }
        $data = json_decode($resBody, true);
        if ($status >= 200 && $status < 300 && is_array($data)) {
            return $data;
        }
        $error = is_array($data) ? ($data['error'] ?? []) : [];
        throw new ApiException(
            (string) ($error['message'] ?? "HTTP {$status}"), $status, (string) ($error['type'] ?? 'api_error'),
            (string) ($error['code'] ?? 'unknown'), $error['param'] ?? null, $resHeaders['request-id'] ?? null,
        );
    }

    /** Pages through a list endpoint with starting_after. */
    public function paginate(string $path, array $params = []): \Generator
    {
        while (true) {
            $page = $this->request('GET', $path, $params);
            foreach ($page['data'] as $item) {
                yield $item;
            }
            if (! ($page['has_more'] ?? false) || ! $page['data']) {
                return;
            }
            $params['starting_after'] = end($page['data'])['id'];
        }
    }

    private function backoff(int $attempt, ?string $retryAfter): int
    {
        if ($retryAfter !== null && ctype_digit($retryAfter)) {
            return min((int) $retryAfter, 10) * 1_000_000;
        }

        return (int) (0.5 * (2 ** $attempt) * 1_000_000) + random_int(0, 250_000);
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    private function send(string $method, string $url, array $headers, ?string $payload): array
    {
        if ($this->transport) {
            return ($this->transport)($method, $url, $headers, $payload);
        }
        $ch = curl_init($url);
        $resHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($headers), $headers),
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$resHeaders) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $resHeaders[strtolower(trim($k))] = trim($v);
                }

                return strlen($line);
            },
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new ConnectionException('Could not reach the MinaPay API: '.$err);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, $resHeaders, (string) $body];
    }
}
