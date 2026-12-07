<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    public const STATUSES = [
        'requires_currency', 'awaiting_payment', 'detected', 'confirmed',
        'underpaid', 'overpaid', 'expired', 'canceled', 'failed',
    ];

    /** Payments that can still receive money, so their address / amount / tag stays reserved. */
    public const OPEN = ['requires_currency', 'awaiting_payment', 'detected', 'underpaid'];

    /** Only these can be canceled: nothing has been sent yet. */
    public const CANCELABLE = ['requires_currency', 'awaiting_payment'];

    protected $guarded = [];

    protected $casts = [
        'fee_rate' => 'decimal:6', 'tax_rate' => 'decimal:4',
        'market_rate_jpy' => 'decimal:10', 'rate_jpy' => 'decimal:10',
        'crypto_amount' => 'decimal:18', 'received_amount' => 'decimal:18',
        'rate_locked_until' => 'datetime', 'detected_at' => 'datetime', 'confirmed_at' => 'datetime',
        'expires_at' => 'datetime', 'last_checked_at' => 'datetime', 'late_check_until' => 'datetime',
        'metadata' => 'array', 'livemode' => 'boolean',
    ];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PaymentStatusLog::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Changes the status and keeps the timeline (payment_status_logs). */
    public function moveTo(string $status, string $source, array $attributes = []): void
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException("Unknown payment status: {$status}");
        }
        $from = $this->status;
        $this->forceFill(['status' => $status] + $attributes)->save();
        if ($from !== $status) {
            $this->statusLogs()->create(['from' => $from, 'to' => $status, 'source' => $source, 'at' => now()]);
        }
    }
}
