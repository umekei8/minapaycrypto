<?php

declare(strict_types=1);

namespace MinaPay;

/** Refund records: the refund itself is sent by the merchant; the API records and checks it. */
final class Refunds extends Service
{
    public function create(string $paymentId, array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/payments/'.self::id($paymentId).'/refunds', [], $params, $opts);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/refunds/'.self::id($id));
    }

    public function update(string $id, array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/refunds/'.self::id($id), [], $params, $opts);
    }

    public function cancel(string $id, string $reason, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/refunds/'.self::id($id).'/cancel', [], ['cancellation_reason' => $reason], $opts);
    }

    /** Filters: payment, status, method, limit, starting_after. */
    public function all(array $params = []): array
    {
        return $this->client->request('GET', '/v1/refunds', $params);
    }

    public function each(array $params = []): \Generator
    {
        return $this->client->paginate('/v1/refunds', $params);
    }

    public function forPayment(string $paymentId): array
    {
        return $this->client->request('GET', '/v1/payments/'.self::id($paymentId).'/refunds');
    }
}
