<?php

namespace App\Services\Banking;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Parses a 全銀協 入出金取引明細 file (種別コード 03): fixed 200-byte records in JIS 8-bit /
 * Shift_JIS (half-width kana), with or without CR LF after each record.
 *
 * Header (1): 種別コード 2, コード区分 1, 作成日 6, 勘定日（自）6, 勘定日（至）6, 銀行コード 4, 銀行名 15,
 *   支店コード 3, 支店名 15, ダミー 3, 預金種目 1, 口座番号 10, 口座名 40, 貸越区分 1, 通帳・証書区分 1, 取引前残高 14.
 * Data (2): 照会番号 8, 勘定日 6, 預入・払出日 6, 入払区分 1 (1 入金, 2 出金), 取引区分 2, 取引金額 12,
 *   うち他店券金額 12, 交換呈示日 6, 不渡返還日 6, 手形・小切手区分 1, 手形・小切手番号 7, 僚店番号 3,
 *   振込依頼人コード 10, 振込依頼人名 48, 仕向銀行名 15, 仕向店名 15, 摘要内容 20, EDI情報 20.
 * Trailer (8): 入金件数 6, 入金額合計 13, 出金件数 6, 出金額合計 13, 貸越区分 1, 取引後残高 14.
 *
 * Banks differ in details, so the parse is checked against the trailer's counts and totals and the
 * file is refused when they do not agree. Dates are YYMMDD in 和暦 (令和) or 西暦; the era is decided
 * from the header's 作成日 (the reading that falls within a year of today).
 */
class ZenginStatement
{
    public const LENGTH = 200;

    private const HEADER = [['kind', 2], ['code_type', 1], ['created', 6], ['from', 6], ['to', 6], ['bank_code', 4], ['bank_name', 15],
        ['branch_code', 3], ['branch_name', 15], [null, 3], ['account_type', 1], ['account_no', 10], ['account_name', 40]];

    private const DATA = [['ref', 8], ['booked', 6], ['value', 6], ['io', 1], ['txn_type', 2], ['amount', 12], ['other_bank', 12],
        [null, 6], [null, 6], [null, 1], [null, 7], [null, 3], ['payer_code', 10], ['payer_name', 48], ['payer_bank', 15], ['payer_branch', 15],
        ['summary', 20], ['edi', 20]];

    private const TRAILER = [['in_count', 6], ['in_total', 13], ['out_count', 6], ['out_total', 13]];

    /**
     * @return array{account: array, from: ?string, to: ?string, deposits: list<array>, in_count: int, in_total: int}
     *
     * @throws RuntimeException with a message for the operator
     */
    public function parse(string $bytes): array
    {
        $records = $this->records($bytes);
        $header = null;
        $deposits = [];
        $count = ['in' => [0, 0], 'out' => [0, 0]];
        $trailer = null;
        $era = null;
        foreach ($records as $i => $r) {
            $type = $r[0];
            if ($type === '1') {
                if ($header) {
                    throw new RuntimeException('口座が複数含まれたファイルです。口座ごとに分けて取り込んでください。');
                }
                $header = $this->fields(substr($r, 1), self::HEADER);
                if ($header['kind'] !== '03') {
                    throw new RuntimeException('入出金取引明細（種別コード 03）のファイルではありません（種別コード '.$header['kind'].'）。');
                }
                $era = $this->era($header['created']);
            } elseif ($type === '2') {
                if (! $header) {
                    throw new RuntimeException('ヘッダー・レコードがありません。');
                }
                $d = $this->fields(substr($r, 1), self::DATA);
                if (! ctype_digit($d['amount']) || ! in_array($d['io'], ['1', '2'], true)) {
                    throw new RuntimeException(($i + 1).'件目のレコードを読み取れません（金額・入払区分）。全銀協形式の入出金取引明細か確認してください。');
                }
                $amount = (int) $d['amount'];
                $key = $d['io'] === '1' ? 'in' : 'out';
                $count[$key][0]++;
                $count[$key][1] += $amount;
                if ($key === 'in') {
                    $deposits[] = [
                        'ref' => $d['ref'], 'booked_on' => $this->date($d['booked'], $era), 'value_on' => $this->date($d['value'], $era, true),
                        'txn_type' => $d['txn_type'], 'amount' => $amount, 'payer_name' => $d['payer_name'], 'payer_bank' => $d['payer_bank'],
                        'payer_branch' => $d['payer_branch'], 'summary' => $d['summary'], 'edi' => $d['edi'],
                    ];
                }
            } elseif ($type === '8') {
                $trailer = $this->fields(substr($r, 1), self::TRAILER);
            } elseif ($type !== '9') {
                throw new RuntimeException(($i + 1).'件目のデータ区分「'.$type.'」は入出金取引明細にありません。');
            }
        }
        if (! $header || ! $trailer) {
            throw new RuntimeException('ヘッダー・トレーラーのそろった入出金取引明細ファイルではありません。');
        }
        if ((int) $trailer['in_count'] !== $count['in'][0] || (int) $trailer['in_total'] !== $count['in'][1]
            || (int) $trailer['out_count'] !== $count['out'][0] || (int) $trailer['out_total'] !== $count['out'][1]) {
            throw new RuntimeException('明細の件数・合計がトレーラー・レコードと一致しません。ファイルの形式が想定と異なる可能性があります（取り込みません）。');
        }

        return [
            'account' => ['bank_code' => $header['bank_code'], 'bank_name' => $header['bank_name'], 'branch_code' => $header['branch_code'],
                'branch_name' => $header['branch_name'], 'account_last4' => substr($header['account_no'], -4)],
            'from' => $this->date($header['from'], $era, true), 'to' => $this->date($header['to'], $era, true),
            'deposits' => $deposits, 'in_count' => $count['in'][0], 'in_total' => $count['in'][1],
        ];
    }

    /** @return list<string> 200-byte records */
    private function records(string $bytes): array
    {
        $bytes = rtrim($bytes, "\x1A\r\n");
        $lines = str_contains($bytes, "\n") ? preg_split('/\r?\n/', $bytes) : str_split($bytes, self::LENGTH);
        $out = [];
        foreach ($lines as $i => $l) {
            $l = rtrim($l, "\r");
            if ($l === '') {
                continue;
            }
            if (strlen($l) !== self::LENGTH) {
                throw new RuntimeException(($i + 1).'行目の長さが '.strlen($l).' バイトです（全銀協形式は1レコード200バイト）。');
            }
            $out[] = $l;
        }
        if (! $out) {
            throw new RuntimeException('ファイルが空です。');
        }

        return $out;
    }

    private function fields(string $r, array $layout): array
    {
        $out = [];
        $pos = 0;
        foreach ($layout as [$name, $len]) {
            if ($name !== null) {
                $out[$name] = trim(mb_convert_encoding(substr($r, $pos, $len), 'UTF-8', 'SJIS-win'), " 　\0");
            }
            $pos += $len;
        }

        return $out;
    }

    /** 'reiwa' or 'western', from the creation date. */
    private function era(string $yymmdd): string
    {
        foreach (['western' => 2000, 'reiwa' => 2018] as $era => $base) {
            $d = $this->make($yymmdd, $base);
            if ($d && abs($d->diffInDays(today())) <= 400) {
                return $era;
            }
        }
        throw new RuntimeException('作成日「'.$yymmdd.'」を日付として読み取れません。');
    }

    private function date(string $yymmdd, string $era, bool $optional = false): ?string
    {
        if ($optional && (trim($yymmdd, '0 ') === '')) {
            return null;
        }
        $d = $this->make($yymmdd, $era === 'reiwa' ? 2018 : 2000);
        if (! $d) {
            throw new RuntimeException('日付「'.$yymmdd.'」を読み取れません。');
        }

        return $d->toDateString();
    }

    private function make(string $yymmdd, int $base): ?Carbon
    {
        if (! preg_match('/^(\d{2})(\d{2})(\d{2})$/', $yymmdd, $m) || ! checkdate((int) $m[2], (int) $m[3], $base + (int) $m[1])) {
            return null;
        }

        return Carbon::create($base + (int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
    }
}
