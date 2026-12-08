<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    protected $casts = ['crypto_amount' => 'decimal:18', 'refunded_at' => 'datetime', 'livemode' => 'boolean', 'metadata' => 'array',
        'chain_issues' => 'array', 'chain_checked_at' => 'datetime', 'customer_notified_at' => 'datetime', 'notify_customer' => 'boolean', 'chain_since' => 'datetime', 'chain_next_check_at' => 'datetime'];

    public const CHAIN = [
        'pending' => ['照合中', 'w'], 'matched' => ['一致', 'ok'], 'mismatch' => ['不一致', 'err'], 'not_found' => ['見つかりません', 'err'],
    ];

    public const CHAIN_ISSUES = ['to_address' => '返金先アドレスへの送金がありません', 'amount' => '数量が記録と違います', 'failed' => 'トランザクションが失敗しています'];

    /** Records on test-mode payments (made with sk_test_ keys) are invisible outside the API, like the payments. */
    protected static function booted(): void
    {
        static::addGlobalScope('live', fn (Builder $q) => $q->where($q->getModel()->getTable().'.livemode', true));
        // A new or changed TxHash (or what it is compared with) starts a fresh chain check.
        static::saving(function (Refund $r) {
            if ($r->isDirty(['tx_hash', 'to_address', 'crypto_amount', 'currency', 'method', 'status'])) {
                $r->restartChainCheck();
            }
        });
    }

    private function restartChainCheck(): void
    {
        $checkable = $this->isCrypto() && $this->tx_hash && $this->status !== 'canceled';
        if (! $checkable) {
            if ($this->chain_status === 'pending' || ! $this->isCrypto() || ! $this->tx_hash) {
                $this->forceFill(['chain_status' => null, 'chain_issues' => null, 'chain_next_check_at' => null]);
            }

            return;
        }
        if ($this->exists && ! $this->isDirty(['tx_hash', 'to_address', 'crypto_amount', 'currency']) && $this->chain_status !== null) {
            return;   // only the status changed (pending → done): the check stands
        }
        $this->forceFill(['chain_status' => 'pending', 'chain_issues' => null, 'chain_checked_at' => null, 'chain_since' => now(),
            'chain_attempts' => 0, 'chain_next_check_at' => now()]);
    }

    /** [label, badge class] of the chain check, or null when there is nothing to check. */
    public function chainBadge(): ?array
    {
        return $this->chain_status ? (self::CHAIN[$this->chain_status] ?? [$this->chain_status, '']) : null;
    }

    public static function anyMode(): Builder
    {
        return static::withoutGlobalScope('live');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class)->withoutGlobalScope('live');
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
        $max = static::anyMode()->lockForUpdate()->pluck('public_id')->map(fn ($c) => (int) substr($c, 3))->max() ?? 0;

        return sprintf('RF-%04d', $max + 1);
    }

    /** payments.refund_status from the records that are not canceled: none, pending, partial, full. */
    public static function syncPaymentStatus(Payment $payment): void
    {
        $live = static::anyMode()->where('payment_id', $payment->id)->where('status', '!=', 'canceled')->get();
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
