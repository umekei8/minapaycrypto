<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Merchant extends Model
{
    protected $guarded = [];

    /** Same defaults as the migration. */
    protected $attributes = ['status' => 'active', 'payment_mode' => 'normal', 'fee_payer' => 'merchant'];

    protected $casts = ['enabled_currencies' => 'array', 'bank_account' => 'encrypted:array'];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(MerchantUser::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
