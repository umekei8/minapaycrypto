<?php

namespace App\Services\Chain;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http as Client;
use Throwable;

/** Shared HTTP helpers: every failure becomes ChainUnavailable. */
trait Http
{
    private function client(): PendingRequest
    {
        return Client::timeout(config('chains.timeout'))->acceptJson();
    }

    private function getJson(string $url, array $query = []): mixed
    {
        try {
            return $this->client()->get($url, $query)->throw()->json();
        } catch (Throwable $e) {
            throw new ChainUnavailable("GET {$url}: ".$e->getMessage(), 0, $e);
        }
    }

    /** JSON-RPC 2.0 call; returns "result". */
    private function rpc(string $url, string $method, array $params): mixed
    {
        try {
            $json = $this->client()->post($url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params])->throw()->json();
        } catch (Throwable $e) {
            throw new ChainUnavailable("{$method}: ".$e->getMessage(), 0, $e);
        }
        if (! is_array($json) || isset($json['error']) || ! array_key_exists('result', $json)) {
            throw new ChainUnavailable("{$method}: ".json_encode($json['error'] ?? 'no result'));
        }

        return $json['result'];
    }
}
