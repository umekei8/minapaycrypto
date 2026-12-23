<?php

namespace App\Support;

/**
 * Turns what people type on a phone into what the forms expect.
 *
 * A Japanese keyboard gives full-width letters, digits and symbols ("０９０－１２３４", "ｔａｒｏ＠example．jp"),
 * turns "-" into "ー" or "－", types "。" for ".", and autocomplete adds spaces. Each method below accepts such
 * input for one kind of field and returns the plain form that is validated and stored. A value that still
 * does not fit afterwards is returned as converted, so validation reports it in the usual way.
 *
 * Japanese text (names, company names, street addresses) is never passed through these methods: it is
 * only trimmed, by the global TrimStrings middleware (which also removes the full-width space U+3000).
 */
final class Input
{
    /** Characters people type for "-": long vowel mark, full-width hyphen-minus, hyphens and dashes, minus sign. */
    public const DASHES = ['ー', '－', '‐', '‑', '‒', '–', '—', '―', '−', 'ｰ', '﹣', '⁃'];

    /** Whitespace including the full-width space and the invisible characters copied from web pages and PDFs. */
    private const SPACE = '[\s\x{3000}\x{00A0}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]';

    /** Full-width letters, digits, symbols and spaces to half-width; nothing else changes. */
    public static function halfWidth(string $value): string
    {
        return mb_convert_kana($value, 'as');
    }

    /** Half-width, with every kind of space (also inside the value) removed. */
    public static function token(string $value): string
    {
        return self::stripSpaces(self::halfWidth($value));
    }

    /** A code or number that may contain "-" (tracking numbers, serials, confirmation codes). */
    public static function code(string $value): string
    {
        return str_replace(self::DASHES, '-', self::token($value));
    }

    /** Spaces and dashes carry no meaning (bank, branch and account numbers, registration numbers): both are dropped. */
    public static function digits(string $value): string
    {
        return str_replace(array_merge(self::DASHES, ['-']), '', self::token($value));
    }

    /** E-mail address: half-width, no spaces, "。" read as ".". */
    public static function email(string $value): string
    {
        return str_replace(['。', '．', '｡'], '.', self::code($value));
    }

    /** URL as typed (webhook endpoints, return URLs). */
    public static function url(string $value): string
    {
        return str_replace(['。', '｡'], '.', self::token($value));
    }

    /** A website: like url(), and "example.com" becomes "https://example.com". */
    public static function website(string $value): string
    {
        $v = self::url($value);
        if ($v !== '' && ! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $v) && preg_match('#^(www\.)?[a-z0-9\-]+(\.[a-z0-9\-]+)+(?:[/:?\#].*)?$#i', $v)) {
            $v = 'https://'.$v;
        }

        return $v;
    }

    /** Phone number: half-width digits, "-" for any dash, single spaces kept as typed. */
    public static function phone(string $value): string
    {
        $v = str_replace(self::DASHES, '-', self::halfWidth($value));
        $v = preg_replace('/'.self::SPACE.'+/u', ' ', $v) ?? $v;

        return trim($v);
    }

    /** Postal code: "〒１２３ー４５６７", "1234567" and "123 4567" become "123-4567". */
    public static function postal(string $value): string
    {
        $v = ltrim(self::code($value), '〒');
        if (preg_match('/^(\d{3})-?(\d{4})$/', $v, $m)) {
            return $m[1].'-'.$m[2];
        }

        return $v;
    }

    /** Whole number such as a yen amount or a quantity: "１，０００円", "¥1,000" and "1 000" become "1000". */
    public static function integer(string $value): string
    {
        return self::number($value, false);
    }

    /** Decimal such as a crypto amount, a percentage or a coordinate: "０．５", "0。5" and "1.5%" are accepted. */
    public static function decimal(string $value): string
    {
        return self::number($value, true);
    }

    /** Latitude or longitude: like decimal(), but a comma is kept ("35.68, 139.76" is a pair, not a thousands separator). */
    public static function coordinate(string $value): string
    {
        return str_replace(array_merge(self::DASHES, ['。', '｡']), array_merge(array_fill(0, count(self::DASHES), '-'), ['.', '.']), self::token($value));
    }

    /** Qualified invoice issuer number: "T" and 13 digits; "ｔ１２３４－…" and 13 digits without "T" are accepted. */
    public static function registrationNumber(string $value): string
    {
        $v = strtoupper(self::digits($value));

        return preg_match('/^\d{13}$/', $v) ? 'T'.$v : $v;
    }

    /**
     * Agent or merchant code (A-001, M-0001): upper case, "-" unified, and the short forms people type
     * ("a1", "M1", "A-0001") written the way the codes are issued.
     */
    public static function partnerCode(string $value): string
    {
        $v = strtoupper(self::code($value));
        if (preg_match('/^([AM])-?(\d{1,9})$/', $v, $m)) {
            return sprintf($m[1] === 'A' ? 'A-%03d' : 'M-%04d', (int) $m[2]);
        }

        return $v;
    }

    /**
     * Bank account holder (口座名義), stored as full-width katakana the way banks print it:
     * hiragana and half-width katakana become full-width katakana, letters and digits half-width upper case.
     * Kanji cannot be converted and is left for validation to reject with an explanation.
     */
    public static function bankHolder(string $value): string
    {
        $v = strtoupper(mb_convert_kana($value, 'KVCas'));
        $v = preg_replace('/'.self::SPACE.'+/u', ' ', $v) ?? $v;

        return trim($v);
    }

    /** A list typed one item per line or separated by commas (IP addresses): half-width, "、" read as ",", "。" as ".". */
    public static function asciiList(string $value): string
    {
        return str_replace(['、', '。', '｡', '､'], [',', '.', '.', ','], self::halfWidth($value));
    }

    /** Removes every kind of space, also the full-width and invisible ones. */
    public static function stripSpaces(string $value): string
    {
        return preg_replace('/'.self::SPACE.'+/u', '', $value) ?? $value;
    }

    private static function number(string $value, bool $decimal): string
    {
        $v = str_replace(self::DASHES, '-', self::token($value));
        $v = str_replace(['¥', '￥', '\\', '円'], '', $v);
        if ($decimal) {
            $v = rtrim(str_replace(['。', '｡'], '.', $v), '%');
        }
        // Thousands separators only where they group digits by three: "1,000" yes, "1,5" no.
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) {
            $v = str_replace(',', '', $v);
        }

        return $v;
    }
}
