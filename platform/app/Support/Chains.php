<?php

namespace App\Support;

use App\Models\Currency;

/** Which blockchain network the app watches (config chains.network). */
class Chains
{
    public const TESTNET_NAMES = ['BTC' => 'testnet4', 'ETH' => 'Sepolia', 'JPYC' => 'Sepolia', 'SOL' => 'devnet', 'XRP' => 'Testnet'];

    public static function testnet(): bool
    {
        return config('chains.network') === 'testnet';
    }

    /** Token contract on the watched network: the master's (mainnet) or the configured test one. */
    public static function contract(string $currency): ?string
    {
        return self::testnet()
            ? (config("chains.ethereum.testnet_contracts.{$currency}") ?: null)
            : Currency::where('code', $currency)->value('contract_address');
    }

    /** "BTC testnet4 / ETH・JPYC Sepolia / …" for notices. */
    public static function testnetLabel(): string
    {
        return 'BTC testnet4 ／ ETH・JPYC Sepolia ／ SOL devnet ／ XRP Testnet';
    }
}
