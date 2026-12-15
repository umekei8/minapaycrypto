<?php

declare(strict_types=1);

namespace MinaPay;

final class Payments extends Service
{
    /** POST /v1/payments. Pass ['idempotency_key' => 'order-10023'] in $opts to tie it to your order. */
    public function create(array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/payments', [], $params, $opts);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payments/'.self::id($id));
    }

    /** POST /v1/payments/{id}: currency (while requires_currency), description, metadata (null removes a key). */
    public function update(string $id, array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/payments/'.self::id($id), [], $params, $opts);
    }

    public function cancel(string $id, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/payments/'.self::id($id).'/cancel', [], [], $opts);
    }

    /** One page: ['data' => [...], 'has_more' => bool]. Filters: status, currency, order_id, created[gte], created[lt], limit, starting_after. */
    public function all(array $params = []): array
    {
        return $this->client->request('GET', '/v1/payments', $params);
    }

    /** Every payment matching $params, page by page. */
    public function each(array $params = []): \Generator
    {
        return $this->client->paginate('/v1/payments', $params);
    }

    /** The payment QR (payment_uri) as an SVG string. */
    public function qrSvg(string $id, int $size = 320, int $margin = 2): string
    {
        return $this->client->request('GET', '/v1/payments/'.self::id($id).'/qr', ['size' => $size, 'margin' => $margin], null, ['raw' => true]);
    }
}
