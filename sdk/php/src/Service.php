<?php

declare(strict_types=1);

namespace MinaPay;

/** Base of the resource services: $mp->payments, $mp->refunds, … */
abstract class Service
{
    public function __construct(protected readonly MinaPay $client) {}

    protected static function id(string $id): string
    {
        return rawurlencode($id);
    }
}
