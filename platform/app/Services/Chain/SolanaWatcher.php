<?php

namespace App\Services\Chain;

use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * Solana Pay: the wallet adds the payment's reference key to the transfer, so
 * getSignaturesForAddress(reference) finds exactly this payment's transactions; a transfer
 * sent without the reference is matched by its exact amount.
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
        $byReference = $this->rpc($url, 'getSignaturesForAddress', [$payment->sol_reference, ['limit' => 10, 'commitment' => 'confirmed']]) ?? [];
        // Wallets that do not speak Solana Pay send without the reference: recent transfers to the
        // address count only with exactly the asked amount (the amount tail keeps it unique).
        $since = $payment->created_at->getTimestamp() - 120;
        $known = array_flip(array_column($byReference, 'signature'));
        $byAddress = array_filter($this->rpc($url, 'getSignaturesForAddress', [$payment->pay_to_address, ['limit' => 20, 'commitment' => 'confirmed']]) ?? [],
            fn ($s) => ! isset($known[$s['signature']]) && isset($s['blockTime']) && $s['blockTime'] >= $since);
        $out = [];
        foreach ([...array_map(fn ($s) => [$s, true], $byReference), ...array_map(fn ($s) => [$s, false], $byAddress)] as [$s, $referenced]) {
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
            $amount = (string) BigDecimal::ofUnscaledValue($lamports, 9);
            if (! $referenced && ! BigDecimal::of($amount)->isEqualTo(BigDecimal::of($payment->crypto_amount))) {
                continue;
            }
            $out[] = new Observed(
                $s['signature'],
                $amount,
                $keys[0] ?? null,
                $tx['slot'] ?? $s['slot'] ?? null,
                self::DEPTH[$s['confirmationStatus'] ?? 'confirmed'] ?? 1,
                isset($tx['blockTime']) ? Carbon::createFromTimestamp($tx['blockTime']) : null,
            );
        }

        return $out;
    }

    /** $skip: signatures already known (claimed or recorded), so their transactions are not fetched again. */
    public function allIncoming(string $currency, string $address, Carbon $since, array $skip = []): array
    {
        $url = config('chains.solana.url');
        $skip = array_flip($skip);
        $out = [];
        foreach ($this->rpc($url, 'getSignaturesForAddress', [$address, ['limit' => 20, 'commitment' => 'confirmed']]) ?? [] as $s) {
            if ($s['err'] !== null || ! isset($s['blockTime']) || $s['blockTime'] < $since->getTimestamp() || isset($skip[$s['signature']])) {
                continue;
            }
            $tx = $this->rpc($url, 'getTransaction', [$s['signature'], ['encoding' => 'jsonParsed', 'commitment' => 'confirmed', 'maxSupportedTransactionVersion' => 0]]);
            if (! $tx || ($tx['meta']['err'] ?? null) !== null) {
                continue;
            }
            $keys = array_map(fn ($k) => is_array($k) ? $k['pubkey'] : $k, $tx['transaction']['message']['accountKeys'] ?? []);
            $i = array_search($address, $keys, true);
            $lamports = $i === false ? 0 : (int) $tx['meta']['postBalances'][$i] - (int) $tx['meta']['preBalances'][$i];
            if ($lamports <= 0) {
                continue;
            }
            $out[] = new Observed($s['signature'], (string) BigDecimal::ofUnscaledValue($lamports, 9), $keys[0] ?? null,
                $tx['slot'] ?? $s['slot'] ?? null, self::DEPTH[$s['confirmationStatus'] ?? 'confirmed'] ?? 1, Carbon::createFromTimestamp($s['blockTime']));
        }

        return $out;
    }
}
