<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A merchant's webhook URL (per mode). The signing secret is stored encrypted and shown once. */
class WebhookEndpoint extends Model
{
    /** Events a merchant can subscribe to (the mockup's list, payments part). */
    public const EVENTS = [
        'payment.created' => '決済を作成',
        'payment.currency_selected' => 'お客様が通貨を選び、数量とレートが固定',
        'payment.detected' => '送金を検知（まだ確定ではない）',
        'payment.confirmed' => '確定（商品の確定・発送はこれを待つ）',
        'payment.underpaid' => '不足入金',
        'payment.overpaid' => '過剰入金で確定',
        'payment.expired' => '期限切れ',
        'payment.canceled' => '取消',
        'payment.failed' => 'チェーン上で無効化',
        'payment.confirmation_delayed' => '承認が遅れている（BTC 120分、その他30分）',
        'payment.late_received' => '期限切れの後に入金を検知（決済は expired のまま）',
        'refund.created' => '返金記録の登録',
        'refund.updated' => '返金記録の更新',
        'refund.canceled' => '返金記録の取消',
        'refund.verified' => '返金の TxHash がチェーン上の送金と一致',
        'refund.verification_failed' => '返金の TxHash が不一致・見つからない',
        'invoice.sent' => '請求書をお客様にメールで送付（再送を含む）',
        'invoice.paid' => '請求書の支払いが完了',
        'invoice.voided' => '請求書の取消',
    ];

    public const MAX_PER_MODE = 5;

    /** After a new secret is issued, the old one still signs for this long. */
    public const ROTATION_HOURS = 24;

    protected $guarded = [];

    protected $hidden = ['secret', 'old_secret'];

    protected $casts = [
        'livemode' => 'boolean', 'enabled_events' => 'array', 'secret' => 'encrypted', 'old_secret' => 'encrypted',
        'old_secret_expires_at' => 'datetime', 'failing_since' => 'datetime', 'disabled_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public static function newSecret(): string
    {
        return 'whsec_'.Str::random(32);
    }

    public static function newPublicId(): string
    {
        return 'we_'.Str::random(20);
    }

    public function wants(string $type): bool
    {
        return $this->disabled_at === null && ($this->enabled_events === null || in_array($type, $this->enabled_events, true));
    }

    /** Secrets that sign now: the current one, and the previous one during a rotation. */
    public function signingSecrets(): array
    {
        $out = [$this->secret];
        if ($this->old_secret && $this->old_secret_expires_at?->isFuture()) {
            $out[] = $this->old_secret;
        }

        return $out;
    }

    public function badge(): array
    {
        return match (true) {
            $this->disabled_at !== null && $this->disabled_reason === 'failing' => ['err', '停止（失敗が継続）'],
            $this->disabled_at !== null => ['', '無効'],
            $this->failing_since !== null => ['w', '失敗あり'],
            default => ['ok', '有効'],
        };
    }
}
