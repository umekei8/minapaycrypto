<?php

/*
 * Exchange-rate sources. The rate used for a payment is the average of the sources
 * that answered within max_age_seconds. Sources without an API key are skipped.
 */
return [
    'max_age_seconds' => (int) env('RATES_MAX_AGE', 300),

    'timeout' => 5,

    'sources' => [
        'coingecko' => [
            'url' => 'https://api.coingecko.com/api/v3/simple/price',
            'key' => env('COINGECKO_API_KEY'),          // optional (demo key raises the limit)
            'ids' => ['BTC' => 'bitcoin', 'ETH' => 'ethereum', 'SOL' => 'solana', 'XRP' => 'ripple', 'USDC' => 'usd-coin', 'USDT' => 'tether'],
        ],
        'bitflyer' => [
            'url' => 'https://api.bitflyer.com/v1/ticker',
            'products' => ['BTC' => 'BTC_JPY', 'ETH' => 'ETH_JPY', 'XRP' => 'XRP_JPY'],
        ],
        'coinmarketcap' => [
            'url' => 'https://pro-api.coinmarketcap.com/v1/cryptocurrency/quotes/latest',
            'key' => env('COINMARKETCAP_API_KEY'),      // required by the provider; skipped when empty
            'symbols' => ['BTC', 'ETH', 'SOL', 'XRP', 'USDC', 'USDT'],
        ],
    ],

    // Pegged currencies: never fetched.
    'fixed' => ['JPYC' => '1'],
];
