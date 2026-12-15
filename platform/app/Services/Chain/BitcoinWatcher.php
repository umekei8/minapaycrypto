<?php

namespace App\Services\Chain;

use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * mempool.space (Esplora API). /address/{a}/txs returns the newest unconfirmed and
 * confirmed transactions; the amount is the sum of the outputs paying the address.
 */
class BitcoinWatcher implements ChainWatcher
{
    use Http;

    public function incoming(Payment $payment): array
    {
        $base = rtrim(config('chains.bitcoin.base_url'), '/');
        $txs = $this->getJson("{$base}/address/{$payment->pay_to_address}/txs");
        if (! is_array($txs)) {
            throw new ChainUnavailable('bitcoin: unexpected answer');
        }
        $tip = null;
        $out = [];
        foreach ($txs as $tx) {
            $sats = 0;
            foreach ($tx['vout'] ?? [] as $o) {
                if (($o['scriptpubkey_address'] ?? null) === $payment->pay_to_address) {
                    $sats += (int) $o['value'];
                }
            }
            if ($sats === 0) {
                continue;   // outgoing or unrelated
            }
            $confirmed = (bool) ($tx['status']['confirmed'] ?? false);
            $height = $confirmed ? (int) $tx['status']['block_height'] : null;
            if ($confirmed && $tip === null) {
                $tip = (int) $this->getJson("{$base}/blocks/tip/height");
            }
            $out[] = new Observed(
                $tx['txid'],
                (string) BigDecimal::ofUnscaledValue($sats, 8),
                $tx['vin'][0]['prevout']['scriptpubkey_address'] ?? null,
                $height,
                $confirmed ? max(1, $tip - $height + 1) : 0,
                $confirmed && isset($tx['status']['block_time']) ? Carbon::createFromTimestamp($tx['status']['block_time']) : null,
            );
        }

        return $out;
    }

    public function allIncoming(string $currency, string $address, Carbon $since): array
    {
        $probe = new Payment(['currency' => $currency, 'pay_to_address' => $address]);

        return array_values(array_filter($this->incoming($probe), fn (Observed $o) => $o->occurredAt !== null && $o->occurredAt->gte($since)));
    }
}
