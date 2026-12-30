<?php

/*
 * Where incoming transfers are read from. Providers can be swapped here without code
 * changes. A chain whose key is missing is skipped (its payments wait, nothing breaks).
 */
// Staging can watch the public test networks (CHAIN_NETWORK=testnet); production is always mainnet.
$testnet = env('APP_ENV') !== 'production' && env('CHAIN_NETWORK') === 'testnet';

return [
    'network' => $testnet ? 'testnet' : 'mainnet',

    'timeout' => 8,

    // How long a chain check is skipped after the previous one (per payment).
    'on_demand_interval' => 5,     // while a customer or terminal is waiting
    'cron_interval' => 30,

    'bitcoin' => [
        'base_url' => env('BTC_API_URL', $testnet ? 'https://mempool.space/testnet4/api' : 'https://mempool.space/api'),
    ],

    'xrpl' => [
        // JSON-RPC servers, tried in order.
        'urls' => array_filter(explode(',', env('XRPL_RPC_URLS', $testnet ? 'https://s.altnet.rippletest.net:51234'
            : 'https://xrplcluster.com,https://s1.ripple.com:51234,https://s2.ripple.com:51234'))),
    ],

    'ethereum' => [
        // Alchemy (alchemy_getAssetTransfers). Without a key ETH / JPYC / USDC are not monitored.
        // Testnet: Sepolia (the Alchemy app must have Ethereum Sepolia enabled).
        'url' => env('ALCHEMY_API_KEY') ? 'https://eth-'.($testnet ? 'sepolia' : 'mainnet').'.g.alchemy.com/v2/'.env('ALCHEMY_API_KEY') : null,
        // Token contracts on the test network (the currency master holds the mainnet ones).
        // Without one, that token is simply not watched on the test network.
        // USDC on Sepolia is Circle's official test token (github.com/circlefin, 6 decimals).
        'testnet_contracts' => [
            'JPYC' => env('JPYC_TESTNET_CONTRACT'),
            'USDC' => env('USDC_TESTNET_CONTRACT', '0x1c7D4B196Cb0C7B01d743Fbc6116a902379C7238'),
        ],
    ],

    // USDC is offered only where USDC_ENABLED=true (set for staging and production in platform-deploy).
    // The currency master's "enabled" flag follows this on every deploy (MasterSeeder).
    'usdc_enabled' => (bool) env('USDC_ENABLED', false),

    // TronGrid (USDT TRC-20). The key is optional (it raises TronGrid's rate limit).
    // Testnet: Nile; USDT_TESTNET_CONTRACT names the test token, without it USDT is not watched there.
    'tron' => [
        'url' => env('TRON_API_URL', $testnet ? 'https://nile.trongrid.io' : 'https://api.trongrid.io'),
        'key' => env('TRONGRID_API_KEY'),
        'testnet_contract' => env('USDT_TESTNET_CONTRACT'),
    ],

    'solana' => [
        // Any Solana JSON-RPC endpoint; a Helius URL with its key for production volume.
        'url' => env('SOLANA_RPC_URL') ?: ($testnet ? 'https://api.devnet.solana.com' : 'https://api.mainnet-beta.solana.com'),
    ],
];
