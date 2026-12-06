<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Rows carry `effective_from`; the row in force on a date is the latest one
 * whose effective_from is on or before that date.
 */
trait EffectiveDated
{
    /** Always store a plain Y-m-d, so lookups and unique keys behave the same on MariaDB and SQLite. */
    public function setEffectiveFromAttribute(CarbonInterface|string $value): void
    {
        $this->attributes['effective_from'] = Carbon::parse($value)->toDateString();
    }

    public function scopeInForceOn(Builder $query, CarbonInterface|string|null $date = null): Builder
    {
        $day = Carbon::parse($date ?? now())->toDateString();

        // whereDate: identical behaviour on MariaDB and SQLite whatever the stored time part
        return $query->whereDate('effective_from', '<=', $day)->orderByDesc('effective_from');
    }

    public static function inForce(CarbonInterface|string|null $date = null): ?static
    {
        return static::query()->inForceOn($date)->first();
    }
}
