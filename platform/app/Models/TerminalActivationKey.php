<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** One-time key (ACT-XXXX-XXXX) a merchant issues to activate a terminal; valid 24 hours. */
class TerminalActivationKey extends Model
{
    public const VALID_HOURS = 24;

    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    /** Creates a key and returns its plain text (shown once; only the hash is stored). */
    public static function issue(Merchant $merchant, ?int $issuedBy = null): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // no 0/O/1/I
        $pick = fn () => implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 4)));
        $plain = 'ACT-'.$pick().'-'.$pick();
        static::create(['merchant_id' => $merchant->id, 'issued_by' => $issuedBy, 'key_hash' => static::hash($plain), 'expires_at' => now()->addHours(self::VALID_HOURS)]);

        return $plain;
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', Str::upper(trim($plain)));
    }

    public static function findUsable(string $plain): ?self
    {
        return static::where('key_hash', static::hash($plain))->whereNull('used_at')->where('expires_at', '>', now())->first();
    }
}
