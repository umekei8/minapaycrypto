<?php

/*
 * Where incoming transfers are read from. Providers can be swapped here without code
 * changes. A chain whose key is missing is skipped (its payments wait, nothing breaks).
 */
return [
    'timeout' => 8,

    // How long a chain check is skipped after the previous one (per payment).
    'on_demand_interval' => 5,     // while a customer or terminal is waiting
    'cron_interval' => 30,

    'bitcoin' => [
        'base_url' => env('BTC_API_URL', 'https://mempool.space/api'),
    ],

    'xrpl' => [
        // JSON-RPC servers, tried in order.
        'urls' => array_filter(explode(',', env('XRPL_RPC_URLS', 'https://xrplcluster.com,https://s1.ripple.com:51234,https://s2.ripple.com:51234'))),
    ],

    'ethereum' => [
        // Alchemy (alchemy_getAssetTransfers). Without a key ETH / JPYC are not monitored.
        'url' => env('ALCHEMY_API_KEY') ? 'https://eth-mainnet.g.alchemy.com/v2/'.env('ALCHEMY_API_KEY') : null,
    ],

    'solana' => [
        // Any Solana JSON-RPC endpoint; a Helius URL with its key for production volume.
        'url' => env('SOLANA_RPC_URL', 'https://api.mainnet-beta.solana.com'),
    ],
];
