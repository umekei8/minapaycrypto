<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** The month-end rates of one month. Confirming them fixes that month's fee invoices. */
class MonthClose extends Model
{
    protected $guarded = [];

    protected $casts = ['rates' => 'array', 'rates_fetched_at' => 'datetime', 'confirmed_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'period';
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(FeeInvoice::class);
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    /** [first moment, first moment of the next month) of a "2026-11" period. */
    public static function range(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $period.'-01 00:00:00');

        return [$start, $start->copy()->addMonthNoOverflow()];
    }

    public static function label(string $period): string
    {
        [$y, $m] = explode('-', $period);

        return (int) $y.'年'.(int) $m.'月';
    }
}
