<?php

namespace App\Services\Chain;

use App\Models\Payment;
use App\Support\Chains;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * TronGrid v1 (GET /v1/accounts/{address}/transactions/trc20): TRC-20 transfers of the currency's
 * contract (USDT) into the address. Solidified (irreversible) transfers count as 1 confirmation,
 * transfers not yet solidified as 0. Amounts come from the integer "value" and the token's decimals.
 */
class TronWatcher implements ChainWatcher
{
    use Http;

    public function incoming(Payment $payment): array
    {
        $contract = Chains::contract($payment->currency)
            ?? throw new ChainUnavailable("{$payment->currency}: contract address is not configured");
        $out = [];
        foreach ([1 => ['only_confirmed' => 'true'], 0 => ['only_unconfirmed' => 'true']] as $confirmations => $filter) {
            foreach ($this->transfers($payment->pay_to_address, $contract, $filter) as $t) {
                $hash = $t['transaction_id'] ?? null;
                if (! $hash || isset($out[$hash]) || ($t['to'] ?? null) !== $payment->pay_to_address
                    || ($t['type'] ?? 'Transfer') !== 'Transfer' || ! ctype_digit((string) ($t['value'] ?? ''))
                    || strcasecmp($t['token_info']['address'] ?? $contract, $contract) !== 0) {
                    continue;
                }
                $decimals = (int) ($t['token_info']['decimals'] ?? Chains::TRC20[$payment->currency]);
                $out[$hash] = new Observed(
                    $hash,
                    (string) BigDecimal::ofUnscaledValue((string) $t['value'], $decimals),
                    $t['from'] ?? null,
                    null,
                    $confirmations,
                    isset($t['block_timestamp']) ? Carbon::createFromTimestampMs((int) $t['block_timestamp']) : null,
                );
            }
        }

        return array_values($out);
    }

    /** @return list<array<string, mixed>> */
    private function transfers(string $address, string $contract, array $filter): array
    {
        $base = rtrim(config('chains.tron.url'), '/');
        $key = config('chains.tron.key');
        try {
            $res = $this->client()->withHeaders($key ? ['TRON-PRO-API-KEY' => $key] : [])
                ->get("{$base}/v1/accounts/{$address}/transactions/trc20", $filter + [
                    'only_to' => 'true', 'contract_address' => $contract, 'limit' => 50,
                ])->throw()->json();
        } catch (\Throwable $e) {
            throw new ChainUnavailable('tron: '.$e->getMessage(), 0, $e);
        }
        if (! is_array($res) || ($res['success'] ?? false) !== true || ! is_array($res['data'] ?? null)) {
            throw new ChainUnavailable('tron: unexpected answer');
        }

        return $res['data'];
    }

    public function allIncoming(string $currency, string $address, Carbon $since): array
    {
        $probe = new Payment(['currency' => $currency, 'pay_to_address' => $address]);

        return array_values(array_filter($this->incoming($probe), fn (Observed $o) => $o->occurredAt !== null && $o->occurredAt->gte($since)));
    }
}
