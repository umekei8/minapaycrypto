<?php

namespace App\Support;

/** Bitcoin-alphabet Base58, used for Solana Pay reference keys (32 random bytes). */
final class Base58
{
    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function encode(string $bytes): string
    {
        $digits = [0];
        foreach (str_split($bytes) as $char) {
            $carry = ord($char);
            foreach ($digits as $i => $d) {
                $carry += $d << 8;
                $digits[$i] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
            while ($carry > 0) {
                $digits[] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
        }
        $out = '';
        if (ltrim($bytes, "\0") === '') {
            return str_repeat('1', strlen($bytes));
        }
        for ($i = 0; $i < strlen($bytes) && $bytes[$i] === "\0"; $i++) {
            $out .= '1';
        }
        foreach (array_reverse($digits) as $i => $d) {
            if ($i === 0 && $d === 0 && count($digits) > 1) {
                continue;
            }
            $out .= self::ALPHABET[$d];
        }

        return $bytes === '' ? '' : $out;
    }
}
