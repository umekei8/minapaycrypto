<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Secret API key of a merchant: sk_live_ (real payments) or sk_test_ (test mode, livemode = false).
 * Only the hash is stored; the whole key is shown once when issued.
 */
class ApiKey extends Model
{
    public const PREFIX = 'sk_live_';

    public const TEST_PREFIX = 'sk_test_';

    /** How long a rotated key keeps working, so the merchant can switch without downtime. */
    public const ROTATION_HOURS = 24;

    protected $guarded = [];

    protected $casts = ['livemode' => 'boolean', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** @return array{0: self, 1: string} the key and its plain text */
    public static function issue(Merchant $merchant, ?MerchantUser $by, bool $livemode = true): array
    {
        $prefix = $livemode ? self::PREFIX : self::TEST_PREFIX;
        $plain = $prefix.Str::random(40);
        $key = static::create(['merchant_id' => $merchant->id, 'livemode' => $livemode, 'prefix' => $prefix, 'key_hash' => hash('sha256', $plain),
            'last4' => substr($plain, -4), 'created_by' => $by?->id]);

        return [$key, $plain];
    }

    public static function findUsable(string $plain): ?self
    {
        if (! str_starts_with($plain, self::PREFIX) && ! str_starts_with($plain, self::TEST_PREFIX)) {
            return null;
        }
        $key = static::where('key_hash', hash('sha256', $plain))->whereNull('revoked_at')->first();

        return $key && $key->isUsable() ? $key : null;
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function masked(): string
    {
        return $this->prefix.'••••••••'.$this->last4;
    }
}
