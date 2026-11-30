<?php
declare(strict_types=1);

/**
 * RateService — shared multi-source JPY rate fetcher.
 *
 * Returns a consistent structure for every currency:
 *   [
 *     'avg'          => float,          // average across all successful sources
 *     'sources'      => ['CoinGecko'=>float, 'Binance'=>float, ...], // name=>value
 *     'source_count' => int,
 *     'fetched_at'   => 'H:i:s',
 *   ]
 *
 * Uses curl when available (XSERVER restricts allow_url_fopen on some plans),
 * with file_get_contents as a fallback.
 */
class RateService
{
    private const COINGECKO_IDS = [
        'BTC'        => 'bitcoin',
        'ETH'        => 'ethereum',
        'XRP'        => 'ripple',
        'USDT_ERC20' => 'tether',
        'USDT_TRC20' => 'tether',
        'SOL'        => 'solana',
    ];

    private const BINANCE_SYMBOLS = [
        'BTC' => 'BTCJPY',
        'ETH' => 'ETHJPY',
        'XRP' => 'XRPJPY',
        'SOL' => 'SOLJPY',
    ];

    private const KRAKEN_PAIRS = [
        'BTC' => 'XBTJPY',
        'ETH' => 'ETHJPY',
        'XRP' => 'XRPJPY',
        'SOL' => 'SOLJPY',
    ];

    /**
     * Fetch rates for the given currency codes.
     * @param string[] $currencies  e.g. ['BTC', 'ETH', 'XRP', 'USDT_ERC20']
     * @return array<string, array{avg:float,sources:array<string,float>,source_count:int,fetched_at:string}>
     */
    public static function fetchRates(array $currencies): array
    {
        // ── 1. Build CoinGecko ID list ──────────────────────────────────────
        $cgIds = [];
        foreach ($currencies as $c) {
            if (isset(self::COINGECKO_IDS[$c])) {
                $cgIds[] = self::COINGECKO_IDS[$c];
            }
        }
        $cgIds = array_unique($cgIds);

        // ── 2. Fetch from all three sources in parallel (best effort) ───────
        $cgData      = [];
        $binanceData = [];
        $krakenData  = [];

        if ($cgIds) {
            $url    = 'https://api.coingecko.com/api/v3/simple/price?ids='
                    . implode(',', $cgIds)
                    . '&vs_currencies=jpy';
            $json = self::httpGet($url, 5);
            if ($json) {
                $cgData = json_decode($json, true) ?? [];
            }
        }

        // Binance: single call returns all tickers (~2 KB)
        $json = self::httpGet('https://api.binance.com/api/v3/ticker/price', 5);
        if ($json) {
            foreach (json_decode($json, true) ?? [] as $t) {
                $binanceData[$t['symbol']] = (float)$t['price'];
            }
        }

        // Kraken: request only the pairs we need
        $krakenPairs = array_unique(array_filter(
            array_map(fn($c) => self::KRAKEN_PAIRS[$c] ?? null, $currencies)
        ));
        if ($krakenPairs) {
            $url  = 'https://api.kraken.com/0/public/Ticker?pair=' . implode(',', $krakenPairs);
            $json = self::httpGet($url, 5);
            if ($json) {
                $decoded = json_decode($json, true);
                foreach ($decoded['result'] ?? [] as $pair => $info) {
                    $krakenData[$pair] = (float)($info['c'][0] ?? 0);
                }
            }
        }

        // ── 3. Assemble per-currency result ────────────────────────────────
        $results = [];
        $now     = date('H:i:s');

        foreach ($currencies as $currency) {
            $values  = [];
            $sources = [];   // name => float

            // CoinGecko
            $cgId = self::COINGECKO_IDS[$currency] ?? null;
            if ($cgId && isset($cgData[$cgId]['jpy'])) {
                $v = (float)$cgData[$cgId]['jpy'];
                if ($v > 0) {
                    $values[]             = $v;
                    $sources['CoinGecko'] = round($v, 2);
                }
            }

            // Binance
            $bSym = self::BINANCE_SYMBOLS[$currency] ?? null;
            if ($bSym && isset($binanceData[$bSym])) {
                $v = $binanceData[$bSym];
                if ($v > 0) {
                    $values[]           = $v;
                    $sources['Binance'] = round($v, 2);
                }
            }

            // Kraken
            $kSym = self::KRAKEN_PAIRS[$currency] ?? null;
            if ($kSym && isset($krakenData[$kSym])) {
                $v = $krakenData[$kSym];
                if ($v > 0) {
                    $values[]          = $v;
                    $sources['Kraken'] = round($v, 2);
                }
            }

            // USDT special: try Binance USDTJPY if nothing else worked
            if (in_array($currency, ['USDT_ERC20', 'USDT_TRC20'], true) && empty($values)) {
                $v = $binanceData['USDTJPY'] ?? 0;
                if ($v > 0) {
                    $values[]                = $v;
                    $sources['Binance(USDT)'] = round($v, 2);
                }
            }

            $avg = $values ? array_sum($values) / count($values) : 0.0;

            $results[$currency] = [
                'avg'          => round($avg, 2),
                'sources'      => $sources,          // assoc: name => value
                'source_count' => count($values),
                'fetched_at'   => $now,
            ];
        }

        return $results;
    }

    /**
     * HTTP GET with curl (preferred) or file_get_contents fallback.
     * Returns the response body, or empty string on failure.
     */
    private static function httpGet(string $url, int $timeout = 8): string
    {
        // Try curl first (works even when allow_url_fopen is off)
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT      => 'MinaPayCrypto/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
            ]);
            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($body !== false && $code === 200) {
                return (string)$body;
            }
        }

        // Fallback: file_get_contents (needs allow_url_fopen=On)
        $ctx  = stream_context_create(['http' => [
            'timeout'       => $timeout,
            'ignore_errors' => true,
            'user_agent'    => 'MinaPayCrypto/1.0',
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        return $body !== false ? (string)$body : '';
    }
}
