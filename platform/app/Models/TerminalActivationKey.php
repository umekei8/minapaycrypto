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

    public const FAILURES = [
        'key_unknown' => 'キーが見つかりません（入力の誤り）', 'key_used' => 'キーは使用済みです', 'key_expired' => 'キーの有効期限（24時間）切れ',
        'bad_login' => 'ログインIDまたはパスワードの誤り', 'login_disabled' => 'ログインできないユーザー（停止中など）',
        'other_merchant' => 'キーとログインの加盟店が違います', 'terminal_in_use' => 'この端末は別の加盟店で使用中', 'terminal_retired' => 'この端末は廃棄済み',
    ];

    /** Why a key that findUsable() did not return cannot be used. */
    public static function whyUnusable(string $plain): string
    {
        $key = static::where('key_hash', static::hash($plain))->first();

        return ! $key ? 'key_unknown' : ($key->used_at ? 'key_used' : 'key_expired');
    }
}
