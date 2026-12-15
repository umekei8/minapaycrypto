<?php

declare(strict_types=1);

namespace MinaPay;

final class Events extends Service
{
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/events/'.self::id($id));
    }

    /** The last 30 days, newest first. Filters: type, limit, starting_after. */
    public function all(array $params = []): array
    {
        return $this->client->request('GET', '/v1/events', $params);
    }

    public function each(array $params = []): \Generator
    {
        return $this->client->paginate('/v1/events', $params);
    }

    /** Sends the event again now, to every endpoint it went to (or to $endpointId only). */
    public function redeliver(string $id, ?string $endpointId = null): array
    {
        return $this->client->request('POST', '/v1/events/'.self::id($id).'/redeliver', [], $endpointId === null ? [] : ['endpoint' => $endpointId]);
    }
}
