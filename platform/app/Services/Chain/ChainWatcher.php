<?php

namespace App\Services\Chain;

use App\Models\Payment;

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
}
