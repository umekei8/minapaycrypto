<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $guarded = [];

    protected $casts = ['confirmations' => 'array', 'enabled' => 'boolean', 'restricted' => 'boolean'];

    /**
     * Currencies a merchant may choose: the enabled ones, except restricted ones (USDT) the operator
     * has not allowed for that merchant.
     */
    public static function offeredTo(Merchant $merchant)
    {
        return static::where('enabled', true)
            ->where(fn ($q) => $q->where('restricted', false)->orWhereIn('code', (array) $merchant->allowed_currencies))
            ->orderBy('sort');
    }

    /** Required confirmations for a payment mode (speed | normal | security). */
    public function requiredConfirmations(string $mode): int
    {
        return (int) ($this->confirmations[$mode] ?? throw new \InvalidArgumentException("Unknown mode: {$mode}"));
    }
}
