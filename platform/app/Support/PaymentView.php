<?php

namespace App\Support;

use App\Models\Currency;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;

/** Labels and formatting of payments for the admin and merchant screens. */
final class PaymentView
{
    /** status => [label, badge class] */
    public const STATUS = [
        'requires_currency' => ['通貨選択待ち', 'i'],
        'awaiting_payment' => ['入金待ち', 'i'],
        'detected' => ['承認待ち', 'w'],
        'confirmed' => ['完了', 'ok'],
        'underpaid' => ['不足入金', 'r'],
        'overpaid' => ['過剰入金', 'w'],
        'expired' => ['期限切れ', ''],
        'canceled' => ['取消済', ''],
        'failed' => ['失敗', 'r'],
    ];

    public const CHANNEL = ['terminal' => '端末', 'link' => 'メールリンク', 'tag' => 'HTMLタグ', 'api' => 'API', 'invoice' => '請求書'];

    public const MODE = ['speed' => 'スピード', 'normal' => 'ノーマル', 'security' => 'セキュリティ'];

    public const SOURCE = ['chain' => 'ブロックチェーン', 'cron' => '自動処理', 'api' => 'API', 'terminal' => '端末', 'admin' => '運営', 'checkout' => '支払画面', 'merchant' => '加盟店',
        'link' => '決済リンク', 'invoice' => '請求書', 'tag' => 'HTMLタグ'];

    /** Public block explorers, transaction pages. */
    private const EXPLORER = [
        'BTC' => 'https://mempool.space/tx/',
        'ETH' => 'https://etherscan.io/tx/',
        'JPYC' => 'https://etherscan.io/tx/',
        'USDC' => 'https://etherscan.io/tx/',
        'SOL' => 'https://solscan.io/tx/',
        'XRP' => 'https://livenet.xrpl.org/transactions/',
        'USDT' => 'https://tronscan.org/#/transaction/',
    ];

    /** Test-network explorers ({h}: the transaction id). */
    private const TESTNET_EXPLORER = [
        'BTC' => 'https://mempool.space/testnet4/tx/{h}',
        'ETH' => 'https://sepolia.etherscan.io/tx/{h}',
        'JPYC' => 'https://sepolia.etherscan.io/tx/{h}',
        'USDC' => 'https://sepolia.etherscan.io/tx/{h}',
        'SOL' => 'https://solscan.io/tx/{h}?cluster=devnet',
        'XRP' => 'https://testnet.xrpl.org/transactions/{h}',
        'USDT' => 'https://nile.tronscan.org/#/transaction/{h}',
    ];

    public const NETWORK = ['bitcoin' => 'Bitcoin', 'ethereum' => 'Ethereum', 'solana' => 'Solana', 'xrpl' => 'XRP Ledger', 'tron' => 'TRON'];

    /** Every known currency (aggregates over stored data); screens list coins(). */
    public const COINS = Chains::ALL;

    /** The currencies offered now (the master's enabled ones), in display order. */
    public static function coins(): array
    {
        try {
            $codes = Currency::where('enabled', true)->orderBy('sort')->pluck('code')->all();
        } catch (QueryException) {
            $codes = [];
        }

        // No database or an empty master (e.g. the API reference built before seeding): the long-standing set.
        return $codes ?: ['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'];
    }

    /** The offered currencies without those allowed merchant by merchant (USDT): for public pages and the API docs. */
    public static function publicCoins(): array
    {
        try {
            $restricted = Currency::where('restricted', true)->pluck('code')->all();
        } catch (QueryException) {
            $restricted = [];
        }

        return array_values(array_diff(self::coins(), $restricted, ['USDT']));
    }

    public static function badge(string $status): string
    {
        $class = self::STATUS[$status][1] ?? '';

        return '<span class="b '.$class.'">'.e(self::label($status)).'</span>';
    }

    /** Status label in the current language (the constants keep the Japanese used elsewhere). */
    public static function label(string $status): string
    {
        return isset(self::STATUS[$status]) ? (string) __(self::STATUS[$status][0]) : $status;
    }

    /** A list of short items (currencies) joined the way the current language writes it. */
    public static function list(array $items): string
    {
        return implode(app()->getLocale() === 'en' ? ', ' : '・', $items);
    }

    public static function coinIcon(?string $currency, int $size = 18): string
    {
        if (! in_array($currency, self::COINS, true)) {
            return '';
        }

        return '<img src="'.asset('img/coins/'.strtolower($currency).'.png').'" alt="" width="'.$size.'" height="'.$size.'" style="vertical-align:-4px;margin-right:4px">';
    }

    /** Crypto amount with the currency's decimals, trailing zeros removed. */
    public static function amount(mixed $value, ?string $currency): string
    {
        if ($value === null) {
            return '—';
        }
        $d = self::decimals($currency);
        $s = (string) BigDecimal::of((string) $value)->toScale($d, RoundingMode::Down);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    public static function decimals(?string $currency): int
    {
        static $cache = [];

        return $currency ? ($cache[$currency] ??= (int) (Currency::where('code', $currency)->value('decimals') ?? 8)) : 8;
    }

    public static function yen(mixed $value): string
    {
        return '¥'.number_format((int) $value);
    }

    /** Yen that can be negative: "−¥1,340" (U+2212 before the sign), "¥1,340". yen() would print "¥-1,340". */
    public static function signedYen(mixed $value): string
    {
        $v = (int) $value;

        return ($v < 0 ? "\u{2212}" : '').'¥'.number_format(abs($v));
    }

    public static function explorer(?string $currency, string $hash): ?string
    {
        if (Chains::testnet()) {
            return isset(self::TESTNET_EXPLORER[$currency]) ? str_replace('{h}', rawurlencode($hash), self::TESTNET_EXPLORER[$currency]) : null;
        }

        return isset(self::EXPLORER[$currency]) ? self::EXPLORER[$currency].rawurlencode($hash) : null;
    }

    public static function shortAddress(?string $a): string
    {
        return $a && strlen($a) > 16 ? substr($a, 0, 8).'…'.substr($a, -6) : (string) $a;
    }

    /** "3 / 6 承認" progress (a block; list cells add the mode below it). */
    public static function progress(Payment $p): string
    {
        $need = (int) $p->required_confirmations;
        if (! $p->currency || in_array($p->status, ['requires_currency', 'awaiting_payment', 'expired', 'canceled'], true)) {
            return '<span class="hint">—</span><br>';
        }
        if ($need === 0) {
            return '<span class="hint">'.e(__('検知で完了')).'</span><br>';
        }
        $cur = min((int) $p->current_confirmations, $need);
        $pct = (int) round($cur / $need * 100);

        return '<div style="min-width:110px"><div class="bar"><i style="width:'.$pct.'%"></i></div><span class="hint">'.e(__(':current / :required 承認', ['current' => $cur, 'required' => $need])).'</span></div>';
    }
}
