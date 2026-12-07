<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record of a refund the merchant made by itself (the platform never sends money).
 * Records are never deleted: a wrong one is canceled with a reason.
 */
class Refund extends Model
{
    public const REASONS = [
        'customer' => 'お客様都合のキャンセル', 'defect' => '商品・サービスの不備', 'overpaid' => '過剰入金の返還',
        'duplicate' => '二重払い', 'late' => '期限切れ後の入金の返還', 'other' => 'その他',
    ];

    public const METHODS = [
        'crypto_same' => '暗号資産（同じ通貨）', 'crypto_other' => '暗号資産（別の通貨）', 'cash' => '現金', 'bank' => '銀行振込', 'other' => 'その他',
    ];

    public const STATUS = ['pending' => ['対応中', 'w'], 'done' => ['返金済', 'ok'], 'canceled' => ['取消済', '']];

    protected $guarded = [];

    protected $casts = ['crypto_amount' => 'decimal:18', 'refunded_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function isCrypto(): bool
    {
        return in_array($this->method, ['crypto_same', 'crypto_other'], true);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** Next RF-0001… (call inside a transaction). */
    public static function nextId(): string
    {
        $max = static::lockForUpdate()->pluck('public_id')->map(fn ($c) => (int) substr($c, 3))->max() ?? 0;

        return sprintf('RF-%04d', $max + 1);
    }

    /** payments.refund_status from the records that are not canceled: none, pending, partial, full. */
    public static function syncPaymentStatus(Payment $payment): void
    {
        $live = static::where('payment_id', $payment->id)->where('status', '!=', 'canceled')->get();
        $done = (int) $live->where('status', 'done')->sum('amount_jpy');
        $status = match (true) {
            $live->isEmpty() => 'none',
            $live->contains('status', 'pending') => 'pending',
            $done >= $payment->total_jpy => 'full',
            default => 'partial',
        };
        $payment->forceFill(['refund_status' => $status])->save();
    }
}
