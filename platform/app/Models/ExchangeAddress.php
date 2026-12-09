<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A known exchange deposit address (operator-maintained list). A match only warns: an address cannot be
 * proven to belong to an exchange or not, so registration is never refused on it.
 */
class ExchangeAddress extends Model
{
    protected $guarded = [];

    /** EVM addresses are case-insensitive and shared by every token on the chain; others match exactly. */
    public static function key(string $address): string
    {
        $a = trim($address);

        return str_starts_with($a, '0x') || str_starts_with($a, '0X') ? strtolower($a) : $a;
    }

    public static function match(string $currency, string $address): ?self
    {
        $key = self::key($address);
        $evm = str_starts_with($key, '0x');

        return static::where('address_key', $key)
            ->where(fn ($q) => $evm ? $q : $q->whereNull('currency')->orWhere('currency', $currency))
            ->get()->first(fn ($e) => $e->address_key === $key);   // exact, whatever the column collation
    }
}
