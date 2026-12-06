<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CashbackTier extends Model
{
    use Concerns\EffectiveDated;

    protected $guarded = [];

    protected $casts = ['effective_from' => 'date', 'rate' => 'decimal:6'];

    /** Rate for the n-th payment of the month; the highest tier applies to every later payment. */
    public static function rateFor(int $nth, $date = null): string
    {
        $day = Carbon::parse($date ?? now())->toDateString();
        $from = static::query()->whereDate('effective_from', '<=', $day)->max('effective_from');
        $tiers = static::query()->where('effective_from', $from)->orderBy('nth')->get();
        if ($tiers->isEmpty()) {
            return '0';
        }
        $tier = $tiers->last(fn ($t) => $t->nth <= $nth) ?? $tiers->first();

        return (string) $tier->rate;
    }
}
