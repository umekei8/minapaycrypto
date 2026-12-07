<?php

namespace App\Services\Chain;

use Illuminate\Support\Carbon;

/** One incoming transfer seen on chain. $amount is in coin units (e.g. BTC, not satoshi). */
final class Observed
{
    public function __construct(
        public readonly string $txHash,
        public readonly string $amount,
        public readonly ?string $from,
        public readonly ?int $blockHeight,
        public readonly int $confirmations,
        public readonly ?Carbon $occurredAt,
    ) {}
}
