<?php

namespace App\Services\Dashboard;

use App\Models\Payment;
use App\Services\Rates\RateService;
use App\Support\PaymentView;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard figures for one merchant or for all of them. Only completed payments count
 * (confirmed or overpaid), by the time they completed, in the application time zone.
 * Received amounts are shown in crypto; yen is the conversion at the current rate.
 */
class Stats
{
    public const COMPLETED = ['confirmed', 'overpaid'];

    public const DAYS = 14;

    public function __construct(private RateService $rates) {}

    /** @param int|list<int>|null $merchantId one merchant, an agent's merchants, or all (null) */
    public function for(int|array|null $merchantId): array
    {
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $from = $monthStart->copy()->min($now->copy()->subDays(self::DAYS - 1)->startOfDay());
        $rows = $this->completed($merchantId, $from);
        $month = $rows->filter(fn ($p) => $p->confirmed_at->gte($monthStart));

        // Same days of the previous month (1st .. today's day number, up to now's time).
        $prevStart = $monthStart->copy()->subMonthNoOverflow();
        $prevEnd = $prevStart->copy()->addDays($now->day - 1)->setTimeFrom($now);
        $prevEnd = $prevEnd->min($monthStart);
        $prevCount = $this->query($merchantId)->whereBetween('confirmed_at', [$prevStart, $prevEnd])->count();

        $coins = [];
        $total = BigDecimal::zero();
        $rateAt = null;
        // Offered currencies, plus any other one that still has payments this month.
        foreach (array_unique([...PaymentView::coins(), ...$month->pluck('currency')->filter()->intersect(PaymentView::COINS)->all()]) as $c) {
            $list = $month->where('currency', $c);
            $qty = $list->reduce(fn (BigDecimal $s, $p) => $s->plus($p->received_amount ?? 0), BigDecimal::zero());
            $rate = $this->rates->current($c);
            $yen = $rate ? $qty->multipliedBy($rate['rate'])->toScale(0, RoundingMode::Down) : null;
            if ($yen) {
                $total = $total->plus($yen);
            }
            if ($rate && (! $rateAt || $rate['as_of']->lt($rateAt))) {
                $rateAt = Carbon::parse($rate['as_of']);
            }
            $coins[$c] = ['qty' => (string) $qty, 'count' => $list->count(), 'rate' => $rate['rate'] ?? null, 'yen' => $yen ? (int) (string) $yen : null];
        }

        $daily = [];
        for ($i = self::DAYS - 1; $i >= 0; $i--) {
            $d = $now->copy()->subDays($i)->toDateString();
            $daily[$d] = 0;
        }
        foreach ($rows as $p) {
            $d = $p->confirmed_at->toDateString();
            if (isset($daily[$d])) {
                $daily[$d]++;
            }
        }
        $hours = array_fill(0, 24, 0);
        foreach ($month as $p) {
            $hours[(int) $p->confirmed_at->format('G')]++;
        }

        return [
            'count' => $month->count(),
            'prev_count' => $prevCount,
            // Today (Japan time) and this month: completed payments and the sum of their billed yen amounts (請求額).
            'today_count' => ($today = $rows->filter(fn ($p) => $p->confirmed_at->gte($now->copy()->startOfDay())))->count(),
            'today_jpy' => (int) $today->sum('total_jpy'),
            'month_jpy' => (int) $month->sum('total_jpy'),
            'coins' => $coins,
            'total_yen' => (int) (string) $total,
            'missing_rates' => array_keys(array_filter($coins, fn ($c) => $c['rate'] === null && $c['count'] > 0)),
            'rate_at' => $rateAt,
            'daily' => $daily,
            'hours' => $hours,
            'channels' => $month->countBy('channel')->sortDesc()->all(),
            'detected' => $this->scope(Payment::where('status', 'detected'), $merchantId)->count(),
        ];
    }

    /** "+8.1%" style change against the same days of the previous month, or null. */
    public static function change(int $now, int $before): ?string
    {
        if ($before === 0) {
            return null;
        }
        $pct = ($now - $before) / $before * 100;

        return ($pct >= 0 ? '+' : '−').number_format(abs($pct), 1).'%';
    }

    private function query(int|array|null $merchantId)
    {
        return $this->scope(Payment::whereIn('status', self::COMPLETED), $merchantId);
    }

    private function scope($query, int|array|null $merchantId)
    {
        return match (true) {
            $merchantId === null => $query,
            is_array($merchantId) => $query->whereIn('merchant_id', $merchantId ?: [0]),
            default => $query->where('merchant_id', $merchantId),
        };
    }

    private function completed(int|array|null $merchantId, Carbon $from): Collection
    {
        return $this->query($merchantId)->where('confirmed_at', '>=', $from)
            ->get(['id', 'currency', 'received_amount', 'channel', 'confirmed_at', 'total_jpy']);
    }
}
