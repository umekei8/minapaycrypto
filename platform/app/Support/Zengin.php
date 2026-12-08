<?php

namespace App\Support;

/**
 * 全銀協フォーマット (総合振込, 種別コード 21): 120-byte records in Shift_JIS, CRLF.
 * Header (1) / data (2, one per transfer) / trailer (8) / end (9).
 * Bank and branch names are optional in the data records and left blank; payees are
 * identified by bank code, branch code, account type and number.
 */
final class Zengin
{
    public const TYPES = ['ordinary' => '1', 'current' => '2'];

    /** Characters a transfer file may carry: half-width katakana, upper-case letters, digits and a few symbols. */
    private const ALLOWED = '/^[ｦ-ﾟA-Z0-9 ().\-\/,｢｣]*$/u';

    private const SMALL = ['ァ' => 'ア', 'ィ' => 'イ', 'ゥ' => 'ウ', 'ェ' => 'エ', 'ォ' => 'オ', 'ャ' => 'ヤ', 'ュ' => 'ユ', 'ョ' => 'ヨ', 'ッ' => 'ツ', 'ヮ' => 'ワ',
        'ｧ' => 'ｱ', 'ｨ' => 'ｲ', 'ｩ' => 'ｳ', 'ｪ' => 'ｴ', 'ｫ' => 'ｵ', 'ｬ' => 'ﾔ', 'ｭ' => 'ﾕ', 'ｮ' => 'ﾖ', 'ｯ' => 'ﾂ',
        'ー' => '-', '－' => '-', '‐' => '-', 'ｰ' => '-', '・' => '.', '･' => '.'];

    /** Normalizes a name for the file (full-width / hiragana / small kana → half-width katakana, upper case), or null if it cannot be. */
    public static function kana(string $text): ?string
    {
        $s = mb_convert_kana(trim($text), 'CKVas');          // hiragana → katakana, everything full-width first
        $s = strtr($s, self::SMALL);
        $s = mb_convert_kana($s, 'kas');                     // katakana / letters / digits / spaces → half-width
        $s = strtr(strtoupper($s), self::SMALL);
        $s = preg_replace('/ {2,}/', ' ', $s);

        return preg_match(self::ALLOWED, $s) ? $s : null;
    }

    /**
     * @param  array{requester_code:string, requester_name:string, bank_code:string, bank_name:string, branch_code:string, branch_name:string, type:string, number:string}  $source
     * @param  list<array{bank_code:string, branch_code:string, type:string, number:string, holder:string, amount:int}>  $rows
     */
    public static function build(array $source, array $rows, \DateTimeInterface $date): string
    {
        $lines = ['1'.'21'.'0'
            .self::num($source['requester_code'], 10).self::txt($source['requester_name'], 40)
            .$date->format('md')
            .self::num($source['bank_code'], 4).self::txt($source['bank_name'] ?? '', 15)
            .self::num($source['branch_code'], 3).self::txt($source['branch_name'] ?? '', 15)
            .(self::TYPES[$source['type']] ?? '1').self::num($source['number'], 7)
            .str_repeat(' ', 17)];
        $total = 0;
        foreach ($rows as $r) {
            $total += $r['amount'];
            $lines[] = '2'.self::num($r['bank_code'], 4).str_repeat(' ', 15).self::num($r['branch_code'], 3).str_repeat(' ', 15)
                .str_repeat(' ', 4).(self::TYPES[$r['type']] ?? '1').self::num($r['number'], 7).self::txt($r['holder'], 30)
                .self::num((string) $r['amount'], 10).'0'.str_repeat(' ', 10).str_repeat(' ', 10).'7'.' '.str_repeat(' ', 7);
        }
        $lines[] = '8'.self::num((string) count($rows), 6).self::num((string) $total, 12).str_repeat(' ', 101);
        $lines[] = '9'.str_repeat(' ', 119);
        foreach ($lines as $l) {
            if (strlen($l) !== 120) {
                throw new \LogicException('Zengin record is not 120 bytes.');
            }
        }

        return implode("\r\n", $lines)."\r\n";
    }

    private static function num(string $v, int $len): string
    {
        if (! preg_match('/^\d+$/', $v) || strlen($v) > $len) {
            throw new \InvalidArgumentException('Not a number of up to '.$len.' digits.');
        }

        return str_pad($v, $len, '0', STR_PAD_LEFT);
    }

    /** Shift_JIS bytes, cut and padded with spaces to the field length. */
    private static function txt(string $v, int $len): string
    {
        $kana = self::kana($v);
        if ($kana === null) {
            throw new \InvalidArgumentException('Characters not allowed in a transfer file.');
        }
        $b = substr(mb_convert_encoding($kana, 'SJIS-win', 'UTF-8'), 0, $len);

        return str_pad($b, $len, ' ');
    }
}
