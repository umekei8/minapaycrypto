<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** 請求書決済: an invoice from a merchant to its customer, paid in crypto from a public page. */
class MerchantInvoice extends Model
{
    public const STATUS = [
        'draft' => ['下書き', ''], 'sent' => ['送信済', 'i'], 'paying' => ['決済処理中', 'w'],
        'paid' => ['完了', 'ok'], 'overdue' => ['期限超過', 'w'], 'void' => ['取消', ''],
    ];

    public const HONORIFICS = ['御中', '様'];

    public const TAX_RATES = ['10' => '10%', '8' => '8%（軽減）', '0' => '対象外'];

    public const PRICE_MODES = ['excl' => '税抜', 'incl' => '税込'];

    public const MAX_LINES = 20;

    protected $guarded = [];

    protected $casts = [
        'lines' => 'array', 'tax' => 'array', 'issued_on' => 'date', 'due_on' => 'date',
        'issued_at' => 'datetime', 'sent_at' => 'datetime', 'opened_at' => 'datetime',
        'last_opened_at' => 'datetime', 'voided_at' => 'datetime', 'livemode' => 'boolean', 'metadata' => 'array',
    ];

    /**
     * Totals the way a qualified invoice states them: consumption tax once per rate
     * (yen fractions cut off), not per line.
     *
     * @param  list<array{description:string, quantity:int, unit_price:int, tax_rate:string}>  $lines
     * @return array{subtotal_jpy:int, total_jpy:int, tax:array<string, array{base:int, tax:int}>}
     */
    public static function totals(array $lines, string $mode): array
    {
        $groups = [];
        foreach ($lines as $l) {
            $r = (string) $l['tax_rate'];
            $groups[$r] = ($groups[$r] ?? 0) + (int) $l['quantity'] * (int) $l['unit_price'];
        }
        krsort($groups, SORT_NUMERIC);
        $tax = [];
        $sum = 0;
        $taxSum = 0;
        foreach ($groups as $r => $amount) {
            $t = $mode === 'incl' ? intdiv($amount * (int) $r, 100 + (int) $r) : intdiv($amount * (int) $r, 100);
            $tax[$r] = ['base' => $mode === 'incl' ? $amount - $t : $amount, 'tax' => $t];
            $sum += $amount;
            $taxSum += $t;
        }

        return $mode === 'incl'
            ? ['subtotal_jpy' => $sum - $taxSum, 'total_jpy' => $sum, 'tax' => $tax]
            : ['subtotal_jpy' => $sum, 'total_jpy' => $sum + $taxSum, 'tax' => $tax];
    }

    public static function nextNumber(int $merchantId): string
    {
        $last = static::where('merchant_id', $merchantId)->whereNotNull('number')->orderByDesc('issued_at')->orderByDesc('id')->value('number');

        return sprintf('MP-INV-%04d', $last ? ((int) substr($last, 7)) + 1 : 1);
    }

    protected static function booted(): void
    {
        static::creating(fn (self $i) => $i->public_id ??= 'inv_'.Str::random(20));
        // Test-mode invoices (made with sk_test_ keys) stay out of the portal, like their payments.
        static::addGlobalScope('live', fn (Builder $q) => $q->where($q->getModel()->getTable().'.livemode', true));
    }

    public static function anyMode(): Builder
    {
        return static::withoutGlobalScope('live');
    }

    public static function newToken(): string
    {
        return Str::random(24);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->withoutGlobalScope('live');
    }

    public function url(): ?string
    {
        return $this->token ? route('pay.invoice', $this->token) : null;
    }

    public function label(): string
    {
        return $this->number ?? '下書き';
    }

    /** "株式会社サンプル 御中"; in English the name alone (the honorific is a Japanese convention). */
    public function addressee(): string
    {
        return app()->getLocale() === 'en' ? (string) $this->customer_name : $this->customer_name.' '.$this->honorific;
    }

    public function status(): string
    {
        $statuses = $this->relationLoaded('payments') ? $this->payments->pluck('status') : null;
        $has = fn (array $set) => $statuses ? $statuses->intersect($set)->isNotEmpty() : $this->payments()->whereIn('status', $set)->exists();

        return match (true) {
            $this->issued_at === null => 'draft',
            $has(PaymentLink::COMPLETED) => 'paid',
            $this->voided_at !== null => 'void',
            $has(PaymentLink::USED) => 'paying',
            $this->due_on->lt(today()) => 'overdue',
            default => 'sent',
        };
    }

    /** New payments can be started (a late payment after the due date is still accepted). */
    public function acceptsPayments(): bool
    {
        return in_array($this->status(), ['sent', 'overdue'], true) && $this->merchant->isActive();
    }

    public function badge(): string
    {
        $state = $this->status();
        [$l, $c] = self::STATUS[$state];
        if ($state === 'sent' && $this->sent_at === null) {
            $l = '発行済';   // finalized through the API without the e-mail
        }

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->customer_email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
