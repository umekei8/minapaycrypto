<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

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

    /** Most entries an allowlist can hold. */
    public const MAX_IPS = 20;

    protected $casts = ['allowed_ips' => 'array', 'livemode' => 'boolean', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];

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

    /** True when the key has no allowlist or the caller's address is on it. */
    public function allowsIp(?string $ip): bool
    {
        $list = $this->allowed_ips ?: [];

        return $list === [] || ($ip !== null && IpUtils::checkIp($ip, $list));
    }

    /**
     * Parses the textarea (one entry per line, or comma / space separated) into a clean list.
     *
     * @return array{0: list<string>, 1: list<string>} [valid entries, invalid entries]
     */
    public static function parseIps(?string $text): array
    {
        $ok = $bad = [];
        foreach (preg_split('/[\s,]+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            [$ip, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $v4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $v6 = ! $v4 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            $bitsOk = $bits === null || (ctype_digit($bits) && (int) $bits <= ($v4 ? 32 : 128) && (int) $bits >= ($v4 ? 8 : 16));
            if (($v4 || $v6) && $bitsOk) {
                $ok[] = $bits === null ? $ip : $ip.'/'.(int) $bits;
            } else {
                $bad[] = mb_substr($entry, 0, 50);
            }
        }

        return [array_values(array_unique($ok)), $bad];
    }

    public function masked(): string
    {
        return $this->prefix.'••••••••'.$this->last4;
    }
}
