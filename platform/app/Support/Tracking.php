<?php

namespace App\Support;

/**
 * Parcel tracking pages of the major Japanese carriers, for a recorded carrier and tracking number.
 * Only numbers that look like that carrier's are linked; anything else is shown as plain text.
 */
class Tracking
{
    public static function url(?string $carrier, ?string $number): ?string
    {
        $n = preg_replace('/[\s\-]+/', '', Input::code((string) $number)) ?? '';
        if ($n === '') {
            return null;
        }

        return match ($carrier) {
            'ヤマト運輸' => preg_match('/^\d{12}$/', $n) ? 'https://toi.kuronekoyamato.co.jp/cgi-bin/tneko?number00=1&number01='.$n : null,
            '佐川急便' => preg_match('/^\d{10,12}$/', $n) ? 'https://k2k.sagawa-exp.co.jp/p/web/okurijosearch.do?okurijoNo='.$n : null,
            '日本郵便' => preg_match('/^(\d{11,13}|[A-Z]{2}\d{9}[A-Z]{2})$/', strtoupper($n))
                ? 'https://trackings.post.japanpost.jp/services/srv/search/direct?searchKind=S002&locale=ja&reqCodeNo1='.strtoupper($n) : null,
            default => null,
        };
    }
}
