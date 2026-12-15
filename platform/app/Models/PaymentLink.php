<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** メールリンク決済: a fixed-price payment page for one customer (or reusable for a fixed-price item). */
class PaymentLink extends Model
{
    /** Choices of the validity period: key => [label, hours]. */
    public const EXPIRES = ['24h' => ['24時間', 24], '3d' => ['3日', 72], '7d' => ['7日', 168], '30d' => ['30日', 720]];

    public const STATUS = [
        'issued' => ['発行済', 'i'], 'sent' => ['送信済', 'i'], 'paying' => ['決済処理中', 'w'],
        'completed' => ['完了', 'ok'], 'expired' => ['期限切れ', ''], 'disabled' => ['無効', ''],
    ];

    /** Payment statuses that use up a one-time link (money arrived or is arriving). */
    public const USED = ['detected', 'confirmed', 'overpaid', 'underpaid'];

    public const COMPLETED = ['confirmed', 'overpaid'];

    protected $guarded = [];

    protected $casts = [
        'reusable' => 'boolean', 'expires_at' => 'datetime', 'sent_at' => 'datetime',
        'opened_at' => 'datetime', 'last_opened_at' => 'datetime', 'disabled_at' => 'datetime',
        'livemode' => 'boolean', 'metadata' => 'array',
    ];

    /** Test-mode links (made with sk_test_ keys) stay out of the portal, like their payments. */
    protected static function booted(): void
    {
        static::addGlobalScope('live', fn (Builder $q) => $q->where($q->getModel()->getTable().'.livemode', true));
        static::creating(function (PaymentLink $l) {
            $l->public_id ??= 'plink_'.Str::random(20);
        });
    }

    public static function anyMode(): Builder
    {
        return static::withoutGlobalScope('live');
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public static function nextNumber(): string
    {
        $last = static::orderByDesc('id')->value('number');   // live links only (global scope)

        return sprintf('L-%04d', $last ? ((int) substr($last, 2)) + 1 : 1);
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

    public function url(): string
    {
        return route('pay.link', $this->token);
    }

    public function completedCount(): int
    {
        return $this->relationLoaded('payments') ? $this->payments->whereIn('status', self::COMPLETED)->count()
            : $this->payments()->whereIn('status', self::COMPLETED)->count();
    }

    /** "0 / 1" or "2 / 無制限" */
    public function usage(): string
    {
        return $this->completedCount().' / '.($this->reusable ? '無制限' : '1');
    }

    public function status(): string
    {
        $statuses = $this->relationLoaded('payments') ? $this->payments->pluck('status') : null;
        $has = fn (array $set) => $statuses ? $statuses->intersect($set)->isNotEmpty() : $this->payments()->whereIn('status', $set)->exists();

        return match (true) {
            $this->disabled_at !== null => 'disabled',
            ! $this->reusable && $has(self::COMPLETED) => 'completed',
            ! $this->reusable && $has(self::USED) => 'paying',
            $this->expires_at->isPast() => 'expired',
            $this->sent_at !== null => 'sent',
            default => 'issued',
        };
    }

    /** New payments can be started from the link. */
    public function acceptsPayments(): bool
    {
        return in_array($this->status(), ['issued', 'sent'], true) && $this->merchant->isActive();
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status()];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** k***@example.com */
    public function maskedEmail(): string
    {
        if (! $this->customer_email) {
            return '—';
        }
        [$local, $domain] = array_pad(explode('@', $this->customer_email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    /** "山田 太郎 様" (in English the name alone); null when no name was given. */
    public function addressee(): ?string
    {
        $name = trim((string) $this->customer_name);
        if ($name === '') {
            return null;
        }

        return app()->getLocale() === 'en' ? $name : $name.' '.($this->honorific ?: '様');
    }
}
