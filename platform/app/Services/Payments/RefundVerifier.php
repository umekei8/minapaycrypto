<?php

namespace App\Services\Payments;

use App\Models\AuditLog;
use App\Models\Refund;
use App\Services\Chain\ChainUnavailable;
use App\Services\Chain\SentTx;
use App\Services\Chain\TxLookup;
use App\Services\Webhooks\Events;
use App\Support\Chains;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Checks a crypto refund's TxHash against the chain: the transaction must exist, have succeeded,
 * and deliver the recorded amount to the recorded address. Runs from the scheduler; a hash the
 * chain does not know yet is retried for a day, one waiting for a block for a week.
 * Test-mode records never touch a chain: test_ok_… matches, test_ng_… does not.
 */
class RefundVerifier
{
    /** Minutes to wait after each "not found" (the first try comes a minute after the hash is saved). */
    public const RETRY_MINUTES = [1, 2, 5, 10, 15, 30, 60, 60, 120, 240, 480];

    public const MISSING_FOR_HOURS = 24;

    public const UNCONFIRMED_FOR_DAYS = 7;

    /** Provider down, or no ETH key: no deadline, just come back later. */
    public const UNAVAILABLE_RETRY_MINUTES = 10;

    public const BATCH = 20;

    public function __construct(private TxLookup $lookup, private Events $events) {}

    /** Check the records that are due. Returns how many were checked. */
    public function runDue(): int
    {
        $due = Refund::anyMode()->where('chain_status', 'pending')->where('status', '!=', 'canceled')
            ->where('chain_next_check_at', '<=', now())->orderBy('chain_next_check_at')->limit(self::BATCH)->get();
        foreach ($due as $refund) {
            $this->check($refund);
        }

        return $due->count();
    }

    public function check(Refund $refund): Refund
    {
        if ($refund->chain_status !== 'pending' || ! $refund->tx_hash || ! $refund->currency) {
            return $refund;
        }
        if (! $refund->livemode) {
            return $this->finish($refund, match (true) {
                str_starts_with($refund->tx_hash, 'test_ok_') => ['matched', null],
                str_starts_with($refund->tx_hash, 'test_ng_') => ['mismatch', ['amount']],
                default => ['not_found', null],
            });
        }
        try {
            $tx = $this->lookup->find($refund->currency, $refund->tx_hash);
        } catch (ChainUnavailable $e) {
            Log::warning('refund chain check unavailable', ['refund' => $refund->public_id, 'currency' => $refund->currency]);

            return $this->later($refund, self::UNAVAILABLE_RETRY_MINUTES, false);
        }

        return match ($tx->state) {
            SentTx::FAILED => $this->finish($refund, ['mismatch', ['failed']]),
            SentTx::FINAL => $this->finish($refund, $this->compare($refund, $tx)),
            SentTx::UNCONFIRMED => $refund->chain_since->copy()->addDays(self::UNCONFIRMED_FOR_DAYS)->isPast()
                ? $this->finish($refund, ['not_found', null]) : $this->later($refund, self::UNAVAILABLE_RETRY_MINUTES, false),
            default => $refund->chain_since->copy()->addHours(self::MISSING_FOR_HOURS)->isPast()
                ? $this->finish($refund, ['not_found', null])
                : $this->later($refund, self::RETRY_MINUTES[min($refund->chain_attempts, count(self::RETRY_MINUTES) - 1)], true),
        };
    }

    /** @return array{0: string, 1: list<string>|null} status and the fields that differ */
    private function compare(Refund $refund, SentTx $tx): array
    {
        $eth = Chains::onEthereum($refund->currency);
        $same = fn (string $a) => $eth ? strcasecmp($a, (string) $refund->to_address) === 0 : $a === $refund->to_address;
        $want = BigDecimal::of((string) $refund->crypto_amount);
        if ($refund->to_address) {
            $mine = array_filter($tx->outputs, fn ($o) => $same($o[0]));
            if (! $mine) {
                return ['mismatch', ['to_address']];
            }
            $got = array_reduce($mine, fn (BigDecimal $sum, $o) => $sum->plus($o[1]), BigDecimal::zero());

            return $got->isEqualTo($want) ? ['matched', null] : ['mismatch', ['amount']];
        }
        // No address recorded: the amount alone, on any one output.
        foreach ($tx->outputs as $o) {
            if (BigDecimal::of($o[1])->isEqualTo($want)) {
                return ['matched', null];
            }
        }

        return ['mismatch', ['amount']];
    }

    /** @param  array{0: string, 1: list<string>|null}  $result */
    private function finish(Refund $refund, array $result): Refund
    {
        [$status, $issues] = $result;

        return DB::transaction(function () use ($refund, $status, $issues) {
            $fresh = Refund::anyMode()->whereKey($refund->id)->lockForUpdate()->first();
            if ($fresh->chain_status !== 'pending' || $fresh->tx_hash !== $refund->tx_hash) {
                return $fresh;   // edited meanwhile: the new hash gets its own check
            }
            $fresh->forceFill(['chain_status' => $status, 'chain_issues' => $issues, 'chain_checked_at' => now(), 'chain_next_check_at' => null])->saveQuietly();
            AuditLog::record($status === 'matched' ? 'refund.verified' : 'refund.verification_failed', null, $fresh,
                null, ['chain_status' => $status] + ($issues ? ['chain_issues' => $issues] : []));
            $this->events->refund($fresh, $status === 'matched' ? 'refund.verified' : 'refund.verification_failed');

            return $fresh;
        });
    }

    private function later(Refund $refund, int $minutes, bool $count): Refund
    {
        // Only if the record still waits on this hash (an edit meanwhile restarted the check).
        Refund::anyMode()->whereKey($refund->id)->where('chain_status', 'pending')->where('tx_hash', $refund->tx_hash)->update([
            'chain_checked_at' => now(), 'chain_next_check_at' => now()->addMinutes($minutes),
            'chain_attempts' => $refund->chain_attempts + ($count ? 1 : 0),
        ]);

        return $refund->refresh();
    }
}
