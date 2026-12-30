<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\UnmatchedTransfer;
use App\Services\Chain\BitcoinWatcher;
use App\Services\Chain\ChainUnavailable;
use App\Services\Chain\ChainWatcher;
use App\Services\Chain\EthereumWatcher;
use App\Services\Chain\SolanaWatcher;
use App\Services\Chain\XrplWatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Finds money that reached a merchant's receiving address but that no payment claimed, so it is
 * never unseen: every address that had a payment in the last WINDOW_HOURS is read, and each
 * transfer since its first such payment that is not a payment's transaction is recorded and alerted.
 * A transfer is only recorded GRACE_MINUTES after it happened, so the normal matching goes first.
 */
class UnmatchedScanner
{
    public const WINDOW_HOURS = 48;

    public const GRACE_MINUTES = 10;

    public function __construct(private Alerts $alerts) {}

    /** @return int transfers newly recorded */
    public function run(): int
    {
        $groups = Payment::query()->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS))->whereNotNull('pay_to_address')
            ->toBase()->selectRaw('merchant_id, currency, pay_to_address, min(created_at) as first_at')
            ->groupBy('merchant_id', 'currency', 'pay_to_address')->get();
        $recorded = 0;
        foreach ($groups as $g) {
            try {
                $recorded += $this->scan((int) $g->merchant_id, $g->currency, $g->pay_to_address, now()->parse($g->first_at)->subMinutes(2));
            } catch (ChainUnavailable $e) {
                Log::warning("Unmatched scan skipped for {$g->currency}: ".$e->getMessage());
            }
        }

        return $recorded;
    }

    private function scan(int $merchantId, string $currency, string $address, Carbon $since): int
    {
        $known = fn (array $hashes) => PaymentTransaction::whereIn('tx_hash', $hashes)->pluck('tx_hash')
            ->merge(UnmatchedTransfer::where('currency', $currency)->whereIn('tx_hash', $hashes)->pluck('tx_hash'))->flip();
        $watcher = $this->watcher($currency);
        $observed = $watcher instanceof SolanaWatcher
            ? $watcher->allIncoming($currency, $address, $since, $this->recentHashes($currency, $address, $since))
            : $watcher->allIncoming($currency, $address, $since);
        $observed = array_values(array_filter($observed, fn ($o) => $o->occurredAt !== null && $o->occurredAt->lte(now()->subMinutes(self::GRACE_MINUTES))));
        if (! $observed) {
            return 0;
        }
        $seen = $known(array_map(fn ($o) => $o->txHash, $observed));
        $new = 0;
        foreach ($observed as $o) {
            if (isset($seen[$o->txHash])) {
                continue;
            }
            UnmatchedTransfer::create([
                'merchant_id' => $merchantId, 'currency' => $currency, 'address' => $address, 'tx_hash' => $o->txHash,
                'amount' => $o->amount, 'from_address' => $o->from, 'occurred_at' => $o->occurredAt,
            ]);
            $new++;
        }
        if ($new) {
            $this->alerts->raise('unmatched', null, "{$currency} の受取アドレスに、どの決済とも照合できない入金が{$new}件あります（未照合の入金で確認）", $currency, $merchantId);
        }

        return $new;
    }

    /** Signatures already recorded for this address (so the Solana scan does not fetch them again). */
    private function recentHashes(string $currency, string $address, Carbon $since): array
    {
        return PaymentTransaction::whereIn('payment_id', Payment::where('currency', $currency)->where('pay_to_address', $address)
            ->where('created_at', '>=', $since)->select('id'))->pluck('tx_hash')
            ->merge(UnmatchedTransfer::where('currency', $currency)->where('address', $address)->pluck('tx_hash'))->all();
    }

    private function watcher(string $currency): ChainWatcher
    {
        return app(match ($currency) {
            'BTC' => BitcoinWatcher::class,
            'XRP' => XrplWatcher::class,
            'ETH', 'JPYC', 'USDC' => EthereumWatcher::class,
            'USDT' => \App\Services\Chain\TronWatcher::class,
            'SOL' => SolanaWatcher::class,
        });
    }
}
