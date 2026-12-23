<?php

namespace App\Support;

/**
 * What people type on a phone often differs from what they type on a PC: a Japanese keyboard gives
 * full-width letters, digits and "＠", turns "-" into "ー" or "－", and autocomplete adds spaces.
 * These helpers turn such input back into the plain ASCII the accounts were registered with.
 */
class LoginInput
{
    private const DASHES = ['ー', '－', '‐', '‑', '–', '—', '―', '−', 'ｰ', '﹣'];

    /** Login ID (merchant / agent code or e-mail): half-width, no spaces, dashes unified. */
    public static function id(string $value): string
    {
        $v = mb_convert_kana($value, 'as');                 // full-width letters, digits, symbols and spaces
        $v = str_replace(self::DASHES, '-', $v);

        return preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $v) ?? $v;
    }

    /** An e-mail address typed on a phone: half-width, no spaces, lower case. */
    public static function email(string $value): string
    {
        return mb_strtolower(self::id($value));
    }

    /** A password as it may have been meant: full-width to half-width, dashes unified, no surrounding spaces. */
    public static function password(string $value): string
    {
        return trim(str_replace(self::DASHES, '-', mb_convert_kana($value, 'as')));
    }

    /** A confirmation code: full-width digits and letters to half-width. */
    public static function code(string $value): string
    {
        return trim(mb_convert_kana($value, 'as'));
    }
}
