<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAlert extends Model
{
    /** type => [label, badge class, shown to the merchant] */
    public const TYPES = [
        'delay' => ['承認遅延', 'w', true],
        'underpaid' => ['不足入金', 'r', true],
        'overpaid' => ['過剰入金', 'w', true],
        'late_payment' => ['期限後入金', 'r', true],
        'tx_failed' => ['送金無効', 'r', true],
        'monitor_error' => ['監視エラー', 'i', false],
        'rate_spread' => ['レート乖離', 'r', false],
        'unmatched' => ['未照合の入金', 'r', false],   // shown to merchants on their own page, not as an alert
    ];

    protected $guarded = [];

    protected $casts = ['raised_at' => 'datetime', 'notified_at' => 'datetime', 'resolved_at' => 'datetime', 'merchant_ack_at' => 'datetime'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }

    public function badge(): string
    {
        return '<span class="b '.(self::TYPES[$this->type][1] ?? '').'">'.e($this->label()).'</span>';
    }

    public function scopeOpen($q)
    {
        return $q->where('status', 'open');
    }

    /** Alerts a merchant may see (monitoring errors are for the operator only). */
    public function scopeForMerchants($q)
    {
        return $q->whereIn('type', array_keys(array_filter(self::TYPES, fn ($t) => $t[2])));
    }
}
