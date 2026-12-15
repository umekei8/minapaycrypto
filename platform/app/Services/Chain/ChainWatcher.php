<?php

namespace App\Services\Chain;

use App\Models\Payment;
use Illuminate\Support\Carbon;

interface ChainWatcher
{
    /**
     * Recent successful transfers into the payment's address. Watchers for XRP and SOL
     * return only those carrying the payment's destination tag / reference key.
     *
     * @return list<Observed>
     *
     * @throws ChainUnavailable
     */
    public function incoming(Payment $payment): array;

    /**
     * Every successful incoming transfer to the address since $since, whatever its tag, reference
     * or amount (used to find transfers that no payment claimed). Unconfirmed ones may be left out.
     *
     * @return list<Observed>
     *
     * @throws ChainUnavailable
     */
    public function allIncoming(string $currency, string $address, Carbon $since): array;
}
