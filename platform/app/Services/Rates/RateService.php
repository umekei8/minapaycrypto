<?php

namespace App\Services\Rates;

use App\Models\Currency;
use App\Models\PaymentAlert;
use App\Models\RateSnapshot;
use App\Models\Setting;
use App\Services\Payments\Alerts;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches JPY rates from several public sources (every minute by the scheduler,
 * or on demand) and averages the fresh ones. All money math uses BigDecimal.
 */
class RateService
{
    /** Fetches every source and stores one snapshot per source and currency. Returns the count stored. */
    public function refresh(): int
    {
        $now = now();
        $rows = [];
        foreach (['coingecko', 'bitflyer', 'coinmarketcap'] as $source) {
            try {
                foreach ($this->{$source}(config("rates.sources.{$source}")) as $currency => $rate) {
                    if ($rate !== null && BigDecimal::of($rate)->isPositive()) {
                        $rows[] = ['currency' => $currency, 'source' => $source, 'rate_jpy' => (string) BigDecimal::of($rate)->toScale(10, RoundingMode::HalfUp), 'fetched_at' => $now];
                    }
                }
            } catch (Throwable $e) {
                Log::warning("Rate source {$source} failed: ".$e->getMessage());
            }
        }
        if ($rows) {
            RateSnapshot::insert($rows);
        }

        return count($rows);
    }

    /**
     * Average of the latest fresh rate of each source, or null when no source is fresh.
     *
     * @return array{rate: string, sources: list<string>, as_of: Carbon}|null
     */
    public function current(string $currency): ?array
    {
        if (isset(config('rates.fixed')[$currency])) {
            return ['rate' => (string) BigDecimal::of(config('rates.fixed')[$currency])->toScale(10), 'sources' => ['fixed'], 'as_of' => now()];
        }
        $fresh = $this->fresh($currency);
        // Sources that disagree too much mean one of them is wrong: no rate, so no payment at a bad price.
        if ($fresh->isEmpty() || $this->spreadTooWide($fresh)) {
            return null;
        }
        $sum = $fresh->reduce(fn (BigDecimal $s, RateSnapshot $r) => $s->plus($r->rate_jpy), BigDecimal::zero());

        return [
            'rate' => (string) $sum->dividedBy($fresh->count(), 10, RoundingMode::HalfUp),
            'sources' => $fresh->pluck('source')->sort()->values()->all(),
            'as_of' => $fresh->min('fetched_at'),
        ];
    }

    /** The latest fresh snapshot of each source. */
    public function fresh(string $currency): Collection
    {
        return RateSnapshot::where('currency', $currency)
            ->where('fetched_at', '>=', now()->subSeconds(config('rates.max_age_seconds')))
            ->orderByDesc('fetched_at')->get()->unique('source')->values();
    }

    /** (max - min) / min in percent, to 2 decimals; null with fewer than two sources. */
    public static function spreadPercent(Collection $snapshots): ?string
    {
        if ($snapshots->count() < 2) {
            return null;
        }
        $rates = $snapshots->map(fn ($r) => BigDecimal::of($r->rate_jpy));
        $min = $rates->reduce(fn ($m, $r) => $m === null || $r->isLessThan($m) ? $r : $m);
        $max = $rates->reduce(fn ($m, $r) => $m === null || $r->isGreaterThan($m) ? $r : $m);

        return (string) $max->minus($min)->multipliedBy(100)->dividedBy($min, 2, RoundingMode::HalfUp);
    }

    public static function maxSpreadPercent(): string
    {
        return (string) Setting::get('rate_max_spread_percent', '2.0');
    }

    private function spreadTooWide(Collection $snapshots): bool
    {
        $spread = self::spreadPercent($snapshots);

        return $spread !== null && BigDecimal::of($spread)->isGreaterThan(self::maxSpreadPercent());
    }

    /** After each fetch: raise an alert for a currency whose sources disagree, resolve it when they agree again. */
    public function checkSpreads(Alerts $alerts): void
    {
        foreach (Currency::where('enabled', true)->pluck('code') as $c) {
            if (isset(config('rates.fixed')[$c])) {
                continue;
            }
            $fresh = $this->fresh($c);
            if ($this->spreadTooWide($fresh)) {
                $alerts->raise('rate_spread', null, "{$c} のレート取得元の差が ".self::spreadPercent($fresh).'% あり、上限 '.self::maxSpreadPercent().'% を超えたため、この通貨の決済を止めています', $c);
            } else {
                PaymentAlert::open()->where('type', 'rate_spread')->where('currency', $c)
                    ->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => '自動復旧']);
            }
        }
    }

    /**
     * The rates to confirm for a month: the average and each source's own value, from a fresh
     * fetch (or the fixed rate). Currencies without a fresh rate are left out.
     *
     * @return array<string, array{rate: string, sources: array<string, string>}>
     */
    public function forClosing(array $currencies): array
    {
        $this->refresh();
        $out = [];
        foreach ($currencies as $c) {
            $avg = $this->current($c);
            if (! $avg) {
                continue;
            }
            $sources = isset(config('rates.fixed')[$c]) ? ['fixed' => $avg['rate']] : $this->fresh($c)
                ->mapWithKeys(fn ($r) => [$r->source => (string) BigDecimal::of($r->rate_jpy)->toScale(10)])->sortKeys()->all();
            $out[$c] = ['rate' => $avg['rate'], 'sources' => $sources];
        }

        return $out;
    }

    /** Like current(), but fetches once when nothing fresh is stored. */
    public function currentOrFetch(string $currency): ?array
    {
        if ($rate = $this->current($currency)) {
            return $rate;
        }
        $this->refresh();

        return $this->current($currency);
    }

    private function coingecko(array $c): array
    {
        $req = Http::timeout(config('rates.timeout'))->acceptJson();
        if (! empty($c['key'])) {
            $req = $req->withHeaders(['x-cg-demo-api-key' => $c['key']]);
        }
        $json = $req->get($c['url'], ['ids' => implode(',', $c['ids']), 'vs_currencies' => 'jpy'])->throw()->json();
        $out = [];
        foreach ($c['ids'] as $currency => $id) {
            $out[$currency] = isset($json[$id]['jpy']) ? $this->num($json[$id]['jpy']) : null;
        }

        return $out;
    }

    private function bitflyer(array $c): array
    {
        $out = [];
        foreach ($c['products'] as $currency => $product) {
            $res = Http::timeout(config('rates.timeout'))->acceptJson()->get($c['url'], ['product_code' => $product]);
            $out[$currency] = $res->successful() && isset($res->json()['ltp']) ? $this->num($res->json()['ltp']) : null;
        }

        return $out;
    }

    private function coinmarketcap(array $c): array
    {
        if (empty($c['key'])) {
            return [];
        }
        $json = Http::timeout(config('rates.timeout'))->acceptJson()->withHeaders(['X-CMC_PRO_API_KEY' => $c['key']])
            ->get($c['url'], ['symbol' => implode(',', $c['symbols']), 'convert' => 'JPY'])->throw()->json();
        $out = [];
        foreach ($c['symbols'] as $s) {
            $q = $json['data'][$s]['quote']['JPY']['price'] ?? ($json['data'][$s][0]['quote']['JPY']['price'] ?? null);
            $out[$s] = $q !== null ? $this->num($q) : null;
        }

        return $out;
    }

    /** JSON numbers arrive as int/float; keep them as exact decimal strings. */
    private function num(int|float|string $v): string
    {
        return is_float($v) ? rtrim(rtrim(sprintf('%.10F', $v), '0'), '.') : (string) $v;
    }
}
