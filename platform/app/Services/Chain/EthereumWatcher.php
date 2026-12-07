<?php

namespace App\Services\Chain;

use App\Models\Currency;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Illuminate\Support\Carbon;

/**
 * Alchemy alchemy_getAssetTransfers: mined ETH transfers (external and internal) or
 * ERC-20 transfers of the currency's contract (JPYC) into the address. Amounts come
 * from rawContract (hex integer + decimals), never from the rounded "value" field.
 */
class EthereumWatcher implements ChainWatcher
{
    use Http;

    public function incoming(Payment $payment): array
    {
        $url = config('chains.ethereum.url') ?? throw new ChainUnavailable('ethereum: ALCHEMY_API_KEY is not set');
        $filter = [
            'fromBlock' => '0x0', 'toBlock' => 'latest', 'toAddress' => $payment->pay_to_address,
            'withMetadata' => true, 'excludeZeroValue' => true, 'maxCount' => '0x32', 'order' => 'desc',
        ];
        if ($payment->currency === 'ETH') {
            $filter['category'] = ['external', 'internal'];
        } else {
            $contract = Currency::where('code', $payment->currency)->value('contract_address')
                ?? throw new ChainUnavailable("{$payment->currency}: contract address is not configured");
            $filter['category'] = ['erc20'];
            $filter['contractAddresses'] = [$contract];
        }
        $transfers = $this->rpc($url, 'alchemy_getAssetTransfers', [$filter])['transfers'] ?? [];
        $tip = $transfers ? $this->hex($this->rpc($url, 'eth_blockNumber', [])) : 0;
        $out = [];
        foreach ($transfers as $t) {
            if (strcasecmp($t['to'] ?? '', $payment->pay_to_address) !== 0 || empty($t['rawContract']['value'])) {
                continue;
            }
            $decimals = isset($t['rawContract']['decimal']) ? $this->hex($t['rawContract']['decimal']) : 18;
            $raw = BigInteger::fromBase(substr($t['rawContract']['value'], 2), 16);
            $height = $this->hex($t['blockNum']);
            $out[] = new Observed(
                $t['hash'],
                (string) BigDecimal::ofUnscaledValue($raw, $decimals),
                $t['from'] ?? null,
                $height,
                max(1, $tip - $height + 1),
                isset($t['metadata']['blockTimestamp']) ? Carbon::parse($t['metadata']['blockTimestamp']) : null,
            );
        }

        return $out;
    }

    private function hex(string $v): int
    {
        return (int) hexdec(substr($v, 2));
    }
}
