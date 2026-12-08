<?php

namespace App\Services\Chain;

/**
 * A transaction looked up by its hash. $outputs lists what it delivered: [address, amount]
 * pairs in whole coins (decimal strings), for the native coin or the one token asked for.
 */
final class SentTx
{
    public const FINAL = 'final';            // in a block / validated ledger

    public const UNCONFIRMED = 'unconfirmed';   // known but not in a block yet

    public const MISSING = 'missing';        // the chain does not know this hash

    public const FAILED = 'failed';          // included but reverted / not successful

    /** @param  list<array{0: string, 1: string}>  $outputs */
    public function __construct(public readonly string $state, public readonly array $outputs = []) {}
}
