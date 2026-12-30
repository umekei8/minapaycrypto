<?php

namespace App\Services\Wallets;

use App\Support\Base58;
use App\Support\Chains;
use kornrunner\Keccak;

/**
 * Offline format and checksum checks of receiving addresses. A typo that passes a
 * checksum is practically impossible, so a valid result means "this is a real address
 * of the right chain", not "the merchant controls it".
 */
class AddressValidator
{
    private const BECH32 = 1;

    private const BECH32M = 0x2BC830A3;

    /** Added when the address starts like a valid one but with a capital letter (e.g. "Bc1…", "R…", "0X…"). */
    private const CAPITAL = '先頭の文字が大文字になっていないかご確認ください。';

    /** Error message in Japanese, or null when the address is valid. */
    public function error(string $currency, string $address): ?string
    {
        return match ($currency) {
            'BTC' => $this->bitcoin($address),
            'ETH', 'JPYC', 'USDC' => $this->ethereum($address),
            'SOL' => $this->solana($address),
            'XRP' => $this->xrp($address),
            'USDT' => $this->tron($address),
            default => '対応していない通貨です。',
        };
    }

    private function bitcoin(string $a): ?string
    {
        if (Chains::testnet()) {
            return $this->bitcoinTestnet($a);
        }
        if (preg_match('/^(bc1|BC1)/', $a)) {
            return $this->segwit($a) ? null : 'Bitcoin のアドレスとして正しくありません（bc1… の形式・チェックサムを確認してください）。';
        }
        if (preg_match('/^bc1/i', $a)) {
            return 'Bitcoin のアドレスは小文字の bc1… で始まります。'.self::CAPITAL;
        }
        if (preg_match('/^[13]/', $a)) {
            $p = Base58::decodeCheck($a);

            return $p !== null && strlen($p) === 21 && in_array(ord($p[0]), [0x00, 0x05], true)
                ? null : 'Bitcoin のアドレスとして正しくありません（文字の誤りがないか確認してください）。';
        }

        return 'Bitcoin のメインネットのアドレス（bc1… / 1… / 3… で始まる）を入力してください。';
    }

    /** Test network (staging): tb1… / m… / n… / 2… only, so a mainnet address is never used there by mistake. */
    private function bitcoinTestnet(string $a): ?string
    {
        if (preg_match('/^(tb1|TB1)/', $a)) {
            return $this->segwit($a, 'tb') ? null : 'Bitcoin テストネットのアドレスとして正しくありません（tb1… の形式・チェックサムを確認してください）。';
        }
        if (preg_match('/^tb1/i', $a)) {
            return 'Bitcoin テストネットのアドレスは小文字の tb1… で始まります。'.self::CAPITAL;
        }
        if (preg_match('/^[MN]/', $a)) {
            return 'Bitcoin テストネットのアドレス（tb1… / m… / n… / 2… で始まる）を入力してください。'.self::CAPITAL;
        }
        if (preg_match('/^[mn2]/', $a)) {
            $p = Base58::decodeCheck($a);

            return $p !== null && strlen($p) === 21 && in_array(ord($p[0]), [0x6F, 0xC4], true)
                ? null : 'Bitcoin テストネットのアドレスとして正しくありません（文字の誤りがないか確認してください）。';
        }

        return '検証環境はテストネットに接続しています。Bitcoin テストネットのアドレス（tb1… / m… / n… / 2… で始まる）を入力してください。';
    }

    /** BIP-173 / BIP-350 segwit address (hrp "bc" on mainnet, "tb" on the test networks). */
    private function segwit(string $a, string $hrp = 'bc'): bool
    {
        if (strtolower($a) !== $a && strtoupper($a) !== $a) {
            return false;   // mixed case is invalid
        }
        $a = strtolower($a);
        $pos = strrpos($a, '1');
        if ($pos === false || substr($a, 0, $pos) !== $hrp || strlen($a) > 90 || strlen($a) - $pos - 1 < 7) {
            return false;
        }
        $charset = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $data = [];
        foreach (str_split(substr($a, $pos + 1)) as $ch) {
            $v = strpos($charset, $ch);
            if ($v === false) {
                return false;
            }
            $data[] = $v;
        }
        $expanded = array_merge(array_map(fn ($c) => ord($c) >> 5, str_split($hrp)), [0], array_map(fn ($c) => ord($c) & 31, str_split($hrp)));
        $const = $this->polymod(array_merge($expanded, $data));
        $version = $data[0];
        if ($version > 16 || $const !== ($version === 0 ? self::BECH32 : self::BECH32M)) {
            return false;
        }
        $program = $this->convertBits(array_slice($data, 1, -6), 5, 8);
        if ($program === null || count($program) < 2 || count($program) > 40) {
            return false;
        }

        return $version !== 0 || in_array(count($program), [20, 32], true);
    }

    private function polymod(array $values): int
    {
        $gen = [0x3B6A57B2, 0x26508E6D, 0x1EA119FA, 0x3D4233DD, 0x2A1462B3];
        $chk = 1;
        foreach ($values as $v) {
            $top = $chk >> 25;
            $chk = (($chk & 0x1FFFFFF) << 5) ^ $v;
            for ($i = 0; $i < 5; $i++) {
                if (($top >> $i) & 1) {
                    $chk ^= $gen[$i];
                }
            }
        }

        return $chk;
    }

    private function convertBits(array $data, int $from, int $to): ?array
    {
        $acc = 0;
        $bits = 0;
        $out = [];
        $max = (1 << $to) - 1;
        foreach ($data as $v) {
            $acc = ($acc << $from) | $v;
            $bits += $from;
            while ($bits >= $to) {
                $bits -= $to;
                $out[] = ($acc >> $bits) & $max;
            }
        }
        if ($bits >= $from || (($acc << ($to - $bits)) & $max)) {
            return null;   // non-zero padding
        }

        return $out;
    }

    private function ethereum(string $a): ?string
    {
        if (str_starts_with($a, '0X')) {
            return 'Ethereum のアドレスは小文字の 0x で始まります。'.self::CAPITAL;
        }
        if (! preg_match('/^0x[0-9a-fA-F]{40}$/', $a)) {
            return 'Ethereum のアドレス（0x で始まる42文字）を入力してください。';
        }
        $hex = substr($a, 2);
        if (strtolower($hex) === str_repeat('0', 40)) {
            return 'このアドレスには送金できません。';
        }
        if (strtolower($hex) !== $hex && strtoupper($hex) !== $hex) {
            // EIP-55 mixed-case checksum
            $hash = Keccak::hash(strtolower($hex), 256);
            for ($i = 0; $i < 40; $i++) {
                if (ctype_alpha($hex[$i]) && (hexdec($hash[$i]) >= 8) !== ctype_upper($hex[$i])) {
                    return 'アドレスのチェックサム（大文字・小文字）が一致しません。文字の誤りがないか確認してください。';
                }
            }
        }

        return null;
    }

    private function solana(string $a): ?string
    {
        $raw = preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $a) ? Base58::decode($a) : null;

        return $raw !== null && strlen($raw) === 32 ? null : 'Solana のアドレスとして正しくありません。';
    }

    private function xrp(string $a): ?string
    {
        if (str_starts_with($a, 'X')) {
            return 'X アドレスには対応していません。r で始まるアドレスと宛先タグを入力してください。';
        }
        if (str_starts_with($a, 'R')) {
            return 'XRP のアドレスは小文字の r で始まります。'.self::CAPITAL;
        }
        $p = str_starts_with($a, 'r') ? Base58::decodeCheck($a, Base58::RIPPLE) : null;

        return $p !== null && strlen($p) === 21 && $p[0] === "\0" ? null : 'XRP のアドレス（r で始まる）として正しくありません。';
    }

    /** TRON (USDT TRC-20): base58check, 21 bytes starting with 0x41, written T… (same on the test network). */
    private function tron(string $a): ?string
    {
        if (str_starts_with($a, '0x') || str_starts_with($a, '0X')) {
            return 'TRON のアドレス（T で始まる34文字）を入力してください。0x… は Ethereum のアドレスです。';
        }
        if (! preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $a)) {
            return preg_match('/^t/', $a) ? 'TRON のアドレスは大文字の T で始まります。'.self::CAPITAL : 'TRON のアドレス（T で始まる34文字）を入力してください。';
        }
        $p = Base58::decodeCheck($a);

        return $p !== null && strlen($p) === 21 && ord($p[0]) === 0x41 ? null : 'TRON のアドレスとして正しくありません（文字の誤りがないか確認してください）。';
    }
}
