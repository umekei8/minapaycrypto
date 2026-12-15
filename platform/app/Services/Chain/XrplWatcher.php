<?php

namespace App\Services\Chain;

use App\Models\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * XRPL JSON-RPC account_tx. Only validated, successful Payment transactions in XRP
 * to the address with the payment's destination tag count (or, sent without any tag, exactly the asked amount), and the amount is
 * meta.delivered_amount (never "Amount": partial payments deliver less).
 */
class XrplWatcher implements ChainWatcher
{
    private const RIPPLE_EPOCH = 946684800;   // 2000-01-01T00:00:00Z

    public function incoming(Payment $payment): array
    {
        $result = $this->accountTx($payment->pay_to_address);
        $out = [];
        foreach ($result['transactions'] ?? [] as $entry) {
            $tx = $entry['tx_json'] ?? $entry['tx'] ?? [];   // API v2 / v1
            $meta = $entry['meta'] ?? [];
            $delivered = $meta['delivered_amount'] ?? null;
            if (($tx['TransactionType'] ?? null) !== 'Payment'
                || ($tx['Destination'] ?? null) !== $payment->pay_to_address
                || ! ($entry['validated'] ?? false)
                || ($meta['TransactionResult'] ?? null) !== 'tesSUCCESS'
                || ! is_string($delivered)) {                                // object = issued token, not XRP
                continue;
            }
            $amount = (string) BigDecimal::ofUnscaledValue($delivered, 6);
            // The payment's own tag; or no tag at all and exactly the asked amount (wallets that drop the tag).
            $tagged = isset($tx['DestinationTag']) && (int) $tx['DestinationTag'] === (int) $payment->destination_tag;
            $untaggedExact = ! isset($tx['DestinationTag']) && $payment->crypto_amount !== null
                && BigDecimal::of($amount)->isEqualTo(BigDecimal::of($payment->crypto_amount))
                && isset($tx['date']) && $payment->created_at->getTimestamp() - 120 <= $tx['date'] + self::RIPPLE_EPOCH;
            if (! $tagged && ! $untaggedExact) {
                continue;
            }
            $out[] = new Observed(
                $entry['hash'] ?? $tx['hash'],
                $amount,
                $tx['Account'] ?? null,
                isset($tx['ledger_index']) ? (int) $tx['ledger_index'] : ($entry['ledger_index'] ?? null),
                1,   // validated ledgers are final
                isset($tx['date']) ? Carbon::createFromTimestamp($tx['date'] + self::RIPPLE_EPOCH) : null,
            );
        }

        return $out;
    }

    private function accountTx(string $account): array
    {
        $last = null;
        foreach (config('chains.xrpl.urls') as $url) {
            try {
                $res = Http::timeout(config('chains.timeout'))->acceptJson()
                    ->post($url, ['method' => 'account_tx', 'params' => [[
                        'account' => $account, 'ledger_index_min' => -1, 'ledger_index_max' => -1, 'limit' => 50, 'forward' => false,
                    ]]])->throw()->json('result');
                if (($res['status'] ?? null) === 'success') {
                    return $res;
                }
                if (($res['error'] ?? null) === 'actNotFound') {
                    return ['transactions' => []];   // address not funded yet: nothing received
                }
                $last = $res['error'] ?? 'unknown error';
            } catch (\Throwable $e) {
                $last = $e->getMessage();
            }
        }
        throw new ChainUnavailable("xrpl: {$last}");
    }

    public function allIncoming(string $currency, string $address, Carbon $since): array
    {
        $out = [];
        foreach ($this->accountTx($address)['transactions'] ?? [] as $entry) {
            $tx = $entry['tx_json'] ?? $entry['tx'] ?? [];
            $meta = $entry['meta'] ?? [];
            $delivered = $meta['delivered_amount'] ?? null;
            if (($tx['TransactionType'] ?? null) !== 'Payment' || ($tx['Destination'] ?? null) !== $address || ! ($entry['validated'] ?? false)
                || ($meta['TransactionResult'] ?? null) !== 'tesSUCCESS' || ! is_string($delivered) || ! isset($tx['date'])) {
                continue;
            }
            $at = Carbon::createFromTimestamp($tx['date'] + self::RIPPLE_EPOCH);
            if ($at->lt($since)) {
                continue;
            }
            $out[] = new Observed($entry['hash'] ?? $tx['hash'], (string) BigDecimal::ofUnscaledValue($delivered, 6), $tx['Account'] ?? null,
                isset($tx['ledger_index']) ? (int) $tx['ledger_index'] : ($entry['ledger_index'] ?? null), 1, $at);
        }

        return $out;
    }
}
