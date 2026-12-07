<?php

namespace App\Services\Chain;

use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * Solana Pay: the wallet adds the payment's reference key to the transfer, so
 * getSignaturesForAddress(reference) finds exactly this payment's transactions.
 * The amount is the recipient's balance change (lamports) in that transaction.
 */
class SolanaWatcher implements ChainWatcher
{
    use Http;

    /** confirmationStatus → confirmations as used in the currency master (speed 0 / normal 1 / security 32). */
    private const DEPTH = ['processed' => 0, 'confirmed' => 1, 'finalized' => 32];

    public function incoming(Payment $payment): array
    {
        $url = config('chains.solana.url');
        $sigs = $this->rpc($url, 'getSignaturesForAddress', [$payment->sol_reference, ['limit' => 10, 'commitment' => 'confirmed']]);
        $out = [];
        foreach ($sigs ?? [] as $s) {
            if ($s['err'] !== null) {
                continue;
            }
            $tx = $this->rpc($url, 'getTransaction', [$s['signature'], ['encoding' => 'jsonParsed', 'commitment' => 'confirmed', 'maxSupportedTransactionVersion' => 0]]);
            if (! $tx || ($tx['meta']['err'] ?? null) !== null) {
                continue;
            }
            $keys = array_map(fn ($k) => is_array($k) ? $k['pubkey'] : $k, $tx['transaction']['message']['accountKeys'] ?? []);
            $i = array_search($payment->pay_to_address, $keys, true);
            if ($i === false) {
                continue;
            }
            $lamports = (int) $tx['meta']['postBalances'][$i] - (int) $tx['meta']['preBalances'][$i];
            if ($lamports <= 0) {
                continue;
            }
            $out[] = new Observed(
                $s['signature'],
                (string) BigDecimal::ofUnscaledValue($lamports, 9),
                $keys[0] ?? null,
                $tx['slot'] ?? $s['slot'] ?? null,
                self::DEPTH[$s['confirmationStatus'] ?? 'confirmed'] ?? 1,
                isset($tx['blockTime']) ? Carbon::createFromTimestamp($tx['blockTime']) : null,
            );
        }

        return $out;
    }
}
