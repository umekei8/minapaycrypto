<?php

namespace App\Models;

use App\Services\Webhooks\Events;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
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

    /** Webhook event type for each status a payment moves to. */
    public const EVENT_TYPES = [
        'awaiting_payment' => 'payment.currency_selected', 'detected' => 'payment.detected', 'confirmed' => 'payment.confirmed',
        'underpaid' => 'payment.underpaid', 'overpaid' => 'payment.overpaid', 'expired' => 'payment.expired',
        'canceled' => 'payment.canceled', 'failed' => 'payment.failed',
    ];

    protected $casts = [
        'fee_rate' => 'decimal:6', 'tax_rate' => 'decimal:4',
        'market_rate_jpy' => 'decimal:10', 'rate_jpy' => 'decimal:10',
        'crypto_amount' => 'decimal:18', 'received_amount' => 'decimal:18', 'fee_crypto' => 'decimal:18',
        'rate_locked_until' => 'datetime', 'detected_at' => 'datetime', 'confirmed_at' => 'datetime',
        'expires_at' => 'datetime', 'last_checked_at' => 'datetime', 'late_check_until' => 'datetime',
        'metadata' => 'array', 'livemode' => 'boolean', 'receipt_sent_at' => 'datetime',
    ];

    /**
     * Platform fee in crypto, tax-exclusive: the received amount times the fee rate, on the
     * part of the price that is the merchant's (a fee paid by the customer is not itself charged).
     */
    public static function feeFor(string $received, string $feeRate, int $amountJpy, int $totalJpy): string
    {
        return (string) BigDecimal::of($received ?: '0')->multipliedBy($feeRate)->multipliedBy($amountJpy)
            ->dividedBy(max($totalJpy, 1), 18, RoundingMode::Down);
    }

    /**
     * Test-mode payments (sk_test_ keys) are invisible by default: lists, totals, fees, rewards and
     * the portals only ever see real payments. Code that handles test payments asks with anyMode().
     */
    protected static function booted(): void
    {
        static::addGlobalScope('live', fn (Builder $q) => $q->where($q->getModel()->getTable().'.livemode', true));
    }

    public static function anyMode(): Builder
    {
        return static::withoutGlobalScope('live');
    }

    /** The customer pages (pay.*) open test payments too; every other page binds real payments only. */
    public function resolveRouteBinding($value, $field = null)
    {
        $q = request()->routeIs('pay.*') ? static::anyMode() : static::query();

        return $q->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(PaymentLink::class, 'payment_link_id')->withoutGlobalScope('live');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(MerchantInvoice::class, 'merchant_invoice_id')->withoutGlobalScope('live');
    }

    public function button(): BelongsTo
    {
        return $this->belongsTo(PaymentButton::class, 'payment_button_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(PaymentAlert::class);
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
            if (isset(self::EVENT_TYPES[$status])) {
                app(Events::class)->payment($this, self::EVENT_TYPES[$status]);
            }
        }
    }
}
