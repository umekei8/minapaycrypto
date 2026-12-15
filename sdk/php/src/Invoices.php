<?php

declare(strict_types=1);

namespace MinaPay;

final class Invoices extends Service
{
    /** A draft; with 'send' => true it is finalized and mailed at once. */
    public function create(array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/invoices', [], $params, $opts);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/invoices/'.self::id($id));
    }

    /** Drafts only; lines replace the whole list. */
    public function update(string $id, array $params, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/invoices/'.self::id($id), [], $params, $opts);
    }

    public function delete(string $id): array
    {
        return $this->client->request('DELETE', '/v1/invoices/'.self::id($id));
    }

    public function finalize(string $id, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/invoices/'.self::id($id).'/finalize', [], [], $opts);
    }

    public function send(string $id, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/invoices/'.self::id($id).'/send', [], [], $opts);
    }

    public function void(string $id, array $opts = []): array
    {
        return $this->client->request('POST', '/v1/invoices/'.self::id($id).'/void', [], [], $opts);
    }

    public function all(array $params = []): array
    {
        return $this->client->request('GET', '/v1/invoices', $params);
    }

    public function each(array $params = []): \Generator
    {
        return $this->client->paginate('/v1/invoices', $params);
    }
}
