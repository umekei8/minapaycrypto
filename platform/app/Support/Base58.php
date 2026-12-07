<?php

namespace App\Support;

/**
 * Base58. The Bitcoin alphabet is used by Bitcoin and Solana (and Solana Pay
 * reference keys); the XRP Ledger uses its own alphabet.
 */
final class Base58
{
    public const BITCOIN = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public const RIPPLE = 'rpshnaf39wBUDNEGHJKLM4PQRST7VWXYZ2bcdeCg65jkm8oFqi1tuvAxyz';

    public static function encode(string $bytes, string $alphabet = self::BITCOIN): string
    {
        if ($bytes === '') {
            return '';
        }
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
        if (ltrim($bytes, "\0") === '') {
            return str_repeat($alphabet[0], strlen($bytes));
        }
        $out = '';
        for ($i = 0; $i < strlen($bytes) && $bytes[$i] === "\0"; $i++) {
            $out .= $alphabet[0];
        }
        foreach (array_reverse($digits) as $i => $d) {
            if ($i === 0 && $d === 0 && count($digits) > 1) {
                continue;
            }
            $out .= $alphabet[$d];
        }

        return $out;
    }

    /** Raw bytes, or null when the text has a character outside the alphabet. */
    public static function decode(string $text, string $alphabet = self::BITCOIN): ?string
    {
        if ($text === '') {
            return '';
        }
        $bytes = [0];
        foreach (str_split($text) as $char) {
            $value = strpos($alphabet, $char);
            if ($value === false) {
                return null;
            }
            $carry = $value;
            foreach ($bytes as $i => $b) {
                $carry += $b * 58;
                $bytes[$i] = $carry & 0xFF;
                $carry >>= 8;
            }
            while ($carry > 0) {
                $bytes[] = $carry & 0xFF;
                $carry >>= 8;
            }
        }
        $lead = strspn($text, $alphabet[0]);
        $body = implode('', array_map('chr', array_reverse($bytes)));
        $body = ltrim($body, "\0");

        return str_repeat("\0", $lead).$body;
    }

    /** Payload of a Base58Check string (4-byte double-SHA-256 checksum), or null. */
    public static function decodeCheck(string $text, string $alphabet = self::BITCOIN): ?string
    {
        $raw = self::decode($text, $alphabet);
        if ($raw === null || strlen($raw) < 5) {
            return null;
        }
        $payload = substr($raw, 0, -4);
        $sum = substr(hash('sha256', hash('sha256', $payload, true), true), 0, 4);

        return hash_equals($sum, substr($raw, -4)) ? $payload : null;
    }
}
