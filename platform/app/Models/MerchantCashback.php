<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A merchant's confirmed cashback for one month (see App\Services\Billing\Cashbacks). */
class MerchantCashback extends Model
{
    public const STATUS = ['unpaid' => ['振込予定', 'w'], 'carried' => ['繰越', 'i'], 'paid' => ['振込済', 'ok'], 'none' => ['対象なし', '']];

    protected $guarded = [];

    protected $casts = ['details' => 'array', 'bank' => 'encrypted:array', 'due_on' => 'date', 'paid_on' => 'date', 'notified_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public static function nextNumber(string $period): string
    {
        $prefix = 'CB-'.substr(str_replace('-', '', $period), 2).'-';
        $last = static::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.sprintf('%04d', $last ? ((int) substr($last, -4)) + 1 : 1);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }
}
