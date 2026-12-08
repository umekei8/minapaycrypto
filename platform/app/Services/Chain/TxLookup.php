<?php

namespace App\Services\Chain;

use App\Models\Currency;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\Http as Client;
use Throwable;

/**
 * Looks a transaction up by its hash on the currency's chain (same providers as the watchers).
 * Network or provider trouble throws ChainUnavailable; an unknown hash is SentTx::MISSING.
 */
class TxLookup
{
    use Http;

    /** keccak256("Transfer(address,address,uint256)") */
    private const ERC20_TRANSFER = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    public function find(string $currency, string $hash): SentTx
    {
        return match ($currency) {
            'BTC' => $this->bitcoin($hash),
            'XRP' => $this->xrpl($hash),
            'SOL' => $this->solana($hash),
            'ETH', 'JPYC' => $this->ethereum($currency, $hash),
            default => throw new ChainUnavailable("{$currency}: no lookup"),
        };
    }

    private function bitcoin(string $txid): SentTx
    {
        if (! preg_match('/^[0-9a-fA-F]{64}$/', $txid)) {
            return new SentTx(SentTx::MISSING);
        }
        $base = rtrim(config('chains.bitcoin.base_url'), '/');
        try {
            $res = $this->client()->get("{$base}/tx/".strtolower($txid));
        } catch (Throwable $e) {
            throw new ChainUnavailable('bitcoin tx: '.$e->getMessage(), 0, $e);
        }
        if (in_array($res->status(), [400, 404], true)) {
            return new SentTx(SentTx::MISSING);
        }
        if (! $res->successful() || ! is_array($tx = $res->json())) {
            throw new ChainUnavailable('bitcoin tx: HTTP '.$res->status());
        }
        $outputs = [];
        foreach ($tx['vout'] ?? [] as $o) {
            if (isset($o['scriptpubkey_address'], $o['value'])) {
                $outputs[] = [$o['scriptpubkey_address'], (string) BigDecimal::ofUnscaledValue((int) $o['value'], 8)];
            }
        }

        return new SentTx(($tx['status']['confirmed'] ?? false) ? SentTx::FINAL : SentTx::UNCONFIRMED, $outputs);
    }

    private function xrpl(string $hash): SentTx
    {
        if (! preg_match('/^[0-9a-fA-F]{64}$/', $hash)) {
            return new SentTx(SentTx::MISSING);
        }
        $last = null;
        foreach (config('chains.xrpl.urls') as $url) {
            try {
                $res = Client::timeout(config('chains.timeout'))->acceptJson()
                    ->post($url, ['method' => 'tx', 'params' => [['transaction' => strtoupper($hash), 'binary' => false]]])->throw()->json('result');
            } catch (Throwable $e) {
                $last = $e->getMessage();

                continue;
            }
            if (($res['error'] ?? null) === 'txnNotFound') {
                return new SentTx(SentTx::MISSING);
            }
            if (($res['status'] ?? null) !== 'success') {
                $last = $res['error'] ?? 'unknown error';

                continue;
            }
            $tx = $res['tx_json'] ?? $res;   // API v2 / v1
            if (! ($res['validated'] ?? false)) {
                return new SentTx(SentTx::UNCONFIRMED);
            }
            if (($res['meta']['TransactionResult'] ?? null) !== 'tesSUCCESS') {
                return new SentTx(SentTx::FAILED);
            }
            $delivered = $res['meta']['delivered_amount'] ?? null;
            $outputs = ($tx['TransactionType'] ?? null) === 'Payment' && is_string($delivered) && isset($tx['Destination'])
                ? [[$tx['Destination'], (string) BigDecimal::ofUnscaledValue($delivered, 6)]] : [];   // object = issued token, not XRP

            return new SentTx(SentTx::FINAL, $outputs);
        }
        throw new ChainUnavailable("xrpl tx: {$last}");
    }

    private function solana(string $signature): SentTx
    {
        if (! preg_match('/^[1-9A-HJ-NP-Za-km-z]{64,90}$/', $signature)) {
            return new SentTx(SentTx::MISSING);
        }
        $tx = $this->rpc(config('chains.solana.url'), 'getTransaction',
            [$signature, ['encoding' => 'jsonParsed', 'commitment' => 'confirmed', 'maxSupportedTransactionVersion' => 0]]);
        if (! $tx) {
            return new SentTx(SentTx::MISSING);   // unknown, or not confirmed yet: both are retried
        }
        if (($tx['meta']['err'] ?? null) !== null) {
            return new SentTx(SentTx::FAILED);
        }
        $keys = array_map(fn ($k) => is_array($k) ? $k['pubkey'] : $k, $tx['transaction']['message']['accountKeys'] ?? []);
        $outputs = [];
        foreach ($keys as $i => $key) {
            $lamports = (int) ($tx['meta']['postBalances'][$i] ?? 0) - (int) ($tx['meta']['preBalances'][$i] ?? 0);
            if ($lamports > 0) {
                $outputs[] = [$key, (string) BigDecimal::ofUnscaledValue($lamports, 9)];
            }
        }

        return new SentTx(SentTx::FINAL, $outputs);
    }

    private function ethereum(string $currency, string $hash): SentTx
    {
        $url = config('chains.ethereum.url') ?? throw new ChainUnavailable('ethereum: ALCHEMY_API_KEY is not set');
        if (! preg_match('/^0x[0-9a-fA-F]{64}$/', $hash)) {
            return new SentTx(SentTx::MISSING);
        }
        $tx = $this->rpc($url, 'eth_getTransactionByHash', [strtolower($hash)]);
        if (! $tx) {
            return new SentTx(SentTx::MISSING);
        }
        if (($tx['blockNumber'] ?? null) === null) {
            return new SentTx(SentTx::UNCONFIRMED);
        }
        $receipt = $this->rpc($url, 'eth_getTransactionReceipt', [strtolower($hash)]);
        if (! $receipt) {
            return new SentTx(SentTx::UNCONFIRMED);
        }
        if (($receipt['status'] ?? null) !== '0x1') {
            return new SentTx(SentTx::FAILED);
        }
        if ($currency === 'ETH') {
            $wei = BigInteger::fromBase(ltrim(substr($tx['value'] ?? '0x0', 2), '0') ?: '0', 16);

            return new SentTx(SentTx::FINAL, isset($tx['to']) && $wei->isPositive() ? [[$tx['to'], (string) BigDecimal::ofUnscaledValue($wei, 18)]] : []);
        }
        $contract = Currency::where('code', $currency)->value('contract_address')
            ?? throw new ChainUnavailable("{$currency}: contract address is not configured");
        $decimals = null;
        $outputs = [];
        foreach ($receipt['logs'] ?? [] as $log) {
            if (strcasecmp($log['address'] ?? '', $contract) !== 0 || ($log['topics'][0] ?? null) !== self::ERC20_TRANSFER || count($log['topics']) < 3) {
                continue;
            }
            // The token's own decimals(), read once from the contract.
            $decimals ??= hexdec(substr($this->rpc($url, 'eth_call', [['to' => $contract, 'data' => '0x313ce567'], 'latest']), 2));
            $raw = BigInteger::fromBase(ltrim(substr($log['data'], 2), '0') ?: '0', 16);
            $outputs[] = ['0x'.substr($log['topics'][2], -40), (string) BigDecimal::ofUnscaledValue($raw, (int) $decimals)];
        }

        return new SentTx(SentTx::FINAL, $outputs);
    }
}
