<?php

namespace App\Support;

use App\Models\Currency;

/** Which blockchain network the app watches (config chains.network). */
class Chains
{
    public const TESTNET_NAMES = ['BTC' => 'testnet4', 'ETH' => 'Sepolia', 'JPYC' => 'Sepolia', 'USDC' => 'Sepolia', 'SOL' => 'devnet', 'XRP' => 'Testnet', 'USDT' => 'Nile'];

    /** Every currency code the system knows; what is offered is the master's enabled ones. */
    public const ALL = ['BTC', 'ETH', 'SOL', 'XRP', 'JPYC', 'USDC', 'USDT'];

    /** ERC-20 tokens on Ethereum, with their decimals on chain (payment URIs). */
    public const TOKENS = ['JPYC' => 18, 'USDC' => 6];

    /** TRC-20 tokens on TRON, with their decimals on chain. */
    public const TRC20 = ['USDT' => 6];

    /** Currencies on Ethereum (ETH and its tokens): same watcher, same 0x addresses. */
    public static function onEthereum(?string $currency): bool
    {
        return $currency === 'ETH' || isset(self::TOKENS[$currency]);
    }

    public static function testnet(): bool
    {
        return config('chains.network') === 'testnet';
    }

    /** Token contract on the watched network: the master's (mainnet) or the configured test one. */
    public static function contract(string $currency): ?string
    {
        if (self::testnet() && isset(self::TRC20[$currency])) {
            return config('chains.tron.testnet_contract') ?: null;
        }

        return self::testnet()
            ? (config("chains.ethereum.testnet_contracts.{$currency}") ?: null)
            : Currency::where('code', $currency)->value('contract_address');
    }

    /** "BTC testnet4 / ETH・JPYC Sepolia / …" for notices. */
    public static function testnetLabel(): string
    {
        $eth = Currency::where('enabled', true)->where('code', 'USDC')->exists() ? 'ETH・JPYC・USDC' : 'ETH・JPYC';

        $tron = config('chains.tron.testnet_contract') && Currency::where('enabled', true)->where('code', 'USDT')->exists() ? ' ／ USDT Nile' : '';

        return "BTC testnet4 ／ {$eth} Sepolia ／ SOL devnet ／ XRP Testnet{$tron}";
    }
}
