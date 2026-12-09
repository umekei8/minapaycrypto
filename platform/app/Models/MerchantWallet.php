<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A merchant's own receiving address for one currency. Payments are sent straight here. */
class MerchantWallet extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'active', 'tag_required' => false];

    protected $casts = ['tag_required' => 'boolean', 'verified_at' => 'datetime', 'checks' => 'array'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public static function activeFor(int $merchantId, string $currency): ?self
    {
        return static::where('merchant_id', $merchantId)->where('currency', $currency)
            ->where('status', 'active')->latest('id')->first();
    }
}
