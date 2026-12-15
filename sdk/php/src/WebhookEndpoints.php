<?php

declare(strict_types=1);

namespace MinaPay;

final class WebhookEndpoints extends Service
{
    /** The response carries the signing secret (whsec_…) once: store it. */
    public function create(array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/webhook_endpoints', [], $params, $opts);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/webhook_endpoints/'.self::id($id));
    }

    public function update(string $id, array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/webhook_endpoints/'.self::id($id), [], $params, $opts);
    }

    public function delete(string $id): array
    {
        return $this->client->request('DELETE', '/v1/webhook_endpoints/'.self::id($id));
    }

    /** A new secret; the old one keeps signing for 24 hours. */
    public function rotateSecret(string $id, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/webhook_endpoints/'.self::id($id).'/rotate_secret', [], [], $opts);
    }

    public function all(): array
    {
        return $this->client->request('GET', '/v1/webhook_endpoints');
    }

    /** Delivery log: limit (1-100), status (pending / succeeded / failed). */
    public function deliveries(string $id, array $params = []): array
    {
        return $this->client->request('GET', '/v1/webhook_endpoints/'.self::id($id).'/deliveries', $params);
    }
}
