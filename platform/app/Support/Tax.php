<?php

namespace App\Support;

/**
 * Consumption tax on integer yen. Fractions of a yen are truncated
 * (one rounding per amount, applied to the tax-exclusive total).
 * Integer arithmetic only, so no float error and no bcmath dependency.
 */
final class Tax
{
    /** Rates are handled in millionths: "0.1000" => 100000. */
    private const SCALE = 1_000_000;

    public static function of(int $amountExclTax, string $rate): int
    {
        return intdiv($amountExclTax * self::micro($rate), self::SCALE);
    }

    public static function inclusive(int $amountExclTax, string $rate): int
    {
        return $amountExclTax + self::of($amountExclTax, $rate);
    }

    private static function micro(string $rate): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,6})\d*)?$/', $rate, $m)) {
            throw new \InvalidArgumentException("Invalid rate: {$rate}");
        }

        return (int) $m[1] * self::SCALE + (int) str_pad($m[2] ?? '', 6, '0');
    }
}
