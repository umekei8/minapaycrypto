<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * MariaDB's default collation compares case-insensitively, ignores trailing spaces and control
 * characters, so "pay_abc" would also find "PAY_ABC " there (sqlite would not). Public ids are
 * exact strings: a lookup only counts when the stored id is byte-for-byte the one asked for.
 */
class ExactId
{
    /**
     * @template T of Model
     *
     * @param  T|null  $found
     * @return T|null
     */
    public static function check(?Model $found, string $id): ?Model
    {
        return $found !== null && $found->getAttribute('public_id') === $id ? $found : null;
    }
}
