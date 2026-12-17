<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A transfer into a merchant's receiving address that no payment claimed. */
class UnmatchedTransfer extends Model
{
    public const STATUS = [
        'open' => ['未対応', 'r'], 'matched' => ['決済に自動で反映', 'ok'], 'assigned' => ['決済に割り当て済', 'ok'], 'dismissed' => ['対象外', ''],
    ];

    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:18', 'occurred_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** A payment claimed the transfer on its own (a late match): the record is closed. */
    public static function claimed(string $currency, string $txHash, int $paymentId): void
    {
        $merchants = static::where('currency', $currency)->where('tx_hash', $txHash)->where('status', 'open')->pluck('merchant_id')->unique();
        static::where('currency', $currency)->where('tx_hash', $txHash)->where('status', 'open')
            ->update(['status' => 'matched', 'payment_id' => $paymentId, 'resolved_at' => now()]);
        foreach ($merchants as $merchantId) {
            static::resolveAlertIfDone((int) $merchantId, $currency);
        }
    }

    /** The merchant's unmatched-transfer alert for this currency closes once nothing is left open. */
    public static function resolveAlertIfDone(int $merchantId, string $currency): void
    {
        if (static::where('merchant_id', $merchantId)->where('currency', $currency)->where('status', 'open')->doesntExist()) {
            PaymentAlert::open()->where('type', 'unmatched')->where('merchant_id', $merchantId)->where('currency', $currency)
                ->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => '未照合の入金をすべて対応済み']);
        }
    }
}
