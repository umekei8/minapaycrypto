<?php

declare(strict_types=1);

namespace MinaPay;

final class PaymentLinks extends Service
{
    public function create(array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/payment_links', [], $params, $opts);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payment_links/'.self::id($id));
    }

    public function deactivate(string $id, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/payment_links/'.self::id($id).'/deactivate', [], [], $opts);
    }

    public function all(array $params = []): array
    {
        return $this->client->request('GET', '/v1/payment_links', $params);
    }

    public function each(array $params = []): \Generator
    {
        return $this->client->paginate('/v1/payment_links', $params);
    }
}
