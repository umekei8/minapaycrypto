<?php

namespace App\Services\Payments;

use App\Mail\PaymentNoticeMail;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\UnmatchedTransfer;
use App\Services\Chain\BitcoinWatcher;
use App\Services\Chain\ChainUnavailable;
use App\Services\Chain\ChainWatcher;
use App\Services\Chain\EthereumWatcher;
use App\Services\Chain\Observed;
use App\Services\Chain\SentTx;
use App\Services\Chain\SolanaWatcher;
use App\Services\Chain\TxLookup;
use App\Services\Chain\XrplWatcher;
use App\Services\Webhooks\Events;
use App\Support\PaymentView;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Reads the chain for one payment and moves it along:
 *   awaiting_payment → detected → confirmed / overpaid
 *   awaiting_payment / detected → underpaid (less than asked; more may follow until expiry)
 *   awaiting_payment / underpaid → expired (checked on chain first)
 *   detected / underpaid → failed (every transfer it counted was reverted or vanished from the chain)
 *
 * Which transfers belong to the payment:
 *  - XRP with its own destination tag, SOL with its reference: every transfer the watcher returns;
 *  - amount-tail currencies: the transfer with exactly the asked amount, or, when this is the
 *    only open payment on the address, any transfer made after the payment was created.
 * A transaction already attributed to another payment is never counted twice.
 */
class PaymentMonitor
{
    public const MONITORED = ['awaiting_payment', 'detected', 'underpaid'];

    /** How long an expired payment's address is still watched for a late transfer. */
    public const LATE_WATCH_HOURS = 24;

    /**
     * An unconfirmed transfer the chain no longer knows (dropped from the mempool, replaced, or
     * reorganised away) is given up after this long; a reverted one at once.
     */
    public const DROP_AFTER_MINUTES = 180;

    public function __construct(private Alerts $alerts) {}

    /** Checks the chain unless it was checked less than $interval seconds ago. */
    public function check(Payment $payment, string $source, int $interval = 0): Payment
    {
        if (! in_array($payment->status, self::MONITORED, true)
            || ($interval > 0 && $payment->last_checked_at && $payment->last_checked_at->gt(now()->subSeconds($interval)))) {
            return $payment;
        }
        $payment->forceFill(['last_checked_at' => now()])->save();
        if (! $payment->livemode) {
            // Test mode: no chain. Only the simulated transfers (TestPayments) and the expiry move it.
            return $this->settle($payment, $source);
        }
        try {
            $observed = $this->watcher($payment->currency)->incoming($payment);
        } catch (ChainUnavailable $e) {
            Log::warning("Chain check skipped for {$payment->public_id}: ".$e->getMessage());
            $this->alerts->chainFailed($payment->currency);

            return $this->expireIfDue($payment, $source, nothingSeen: false);
        }
        $this->alerts->chainOk($payment->currency);
        $vanished = $this->vanished($payment, $observed);

        return DB::transaction(function () use ($payment, $observed, $source, $vanished) {
            $payment = Payment::anyMode()->whereKey($payment->id)->lockForUpdate()->first();
            if (! in_array($payment->status, self::MONITORED, true)) {
                return $payment;
            }
            foreach ($this->belonging($payment, $observed) as $o) {
                UnmatchedTransfer::claimed($payment->currency, $o->txHash, $payment->id);
                PaymentTransaction::updateOrCreate(
                    ['payment_id' => $payment->id, 'tx_hash' => $o->txHash],
                    ['amount' => $o->amount, 'from_address' => $o->from, 'block_height' => $o->blockHeight,
                        'confirmations' => $o->confirmations, 'detected_at' => $o->occurredAt ?? now(),
                        'status' => $o->confirmations >= $payment->required_confirmations ? 'confirmed' : 'pending'],
                );
            }

            if ($vanished) {
                PaymentTransaction::whereIn('id', $vanished)->where('status', 'pending')->update(['status' => 'dropped']);
            }

            return $this->advance($payment, $source);
        });
    }

    /**
     * Recorded transfers, not yet confirmed, that the watcher no longer returns: each is looked up
     * by its hash. Returns the ids of those that failed on chain or stayed unknown for DROP_AFTER_MINUTES.
     * A lookup that cannot be made changes nothing.
     *
     * @param  list<Observed>  $observed
     * @return list<int>
     */
    private function vanished(Payment $payment, array $observed): array
    {
        $seen = array_flip(array_map(fn ($o) => $o->txHash, $observed));
        $gone = [];
        foreach ($payment->transactions()->where('status', 'pending')->get() as $t) {
            if (isset($seen[$t->tx_hash])) {
                continue;
            }
            try {
                $tx = app(TxLookup::class)->find($payment->currency, $t->tx_hash);
            } catch (ChainUnavailable) {
                continue;
            }
            if ($tx->state === SentTx::FAILED
                || ($tx->state === SentTx::MISSING && $t->created_at->lte(now()->subMinutes(self::DROP_AFTER_MINUTES)))) {
                $gone[] = $t->id;
            }
        }

        return $gone;
    }

    /** Re-reads the payment's recorded transfers and moves it on (used by test mode). */
    public function settle(Payment $payment, string $source): Payment
    {
        return DB::transaction(fn () => $this->advance(Payment::anyMode()->whereKey($payment->id)->lockForUpdate()->first(), $source));
    }

    private function advance(Payment $payment, string $source): Payment
    {
        $all = $payment->transactions()->get();
        $txs = $all->where('status', '!=', 'dropped');
        if ($txs->isEmpty()) {
            if ($all->isNotEmpty()) {
                // Everything that had arrived turned out invalid on chain.
                return $this->move($payment, 'failed', $source, ['received_amount' => '0', 'current_confirmations' => 0]);
            }

            return $this->expireIfDue($payment, $source, nothingSeen: true);
        }
        $received = $txs->reduce(fn (BigDecimal $s, $t) => $s->plus($t->amount), BigDecimal::zero());
        $confirmations = (int) $txs->min('confirmations');
        $asked = BigDecimal::of($payment->crypto_amount);
        $attrs = ['received_amount' => (string) $received, 'current_confirmations' => $confirmations,
            'detected_at' => $payment->detected_at ?? now()];

        if ($received->isLessThan($asked)) {
            if ($payment->expires_at->isPast()) {
                return $this->move($payment, 'expired', $source, $attrs);
            }

            return $this->move($payment, 'underpaid', $source, $attrs);
        }
        if ($confirmations >= $payment->required_confirmations) {
            return $this->move($payment, $received->isGreaterThan($asked) ? 'overpaid' : 'confirmed', $source,
                $attrs + ['confirmed_at' => now(), 'fee_crypto' => Payment::feeFor((string) $received, (string) $payment->fee_rate, $payment->amount_jpy, $payment->total_jpy)]);
        }

        return $this->move($payment, 'detected', $source, $attrs);
    }

    private function expireIfDue(Payment $payment, string $source, bool $nothingSeen): Payment
    {
        // Without a working data source an awaiting payment is not expired: money may have arrived.
        if ($nothingSeen && $payment->status === 'awaiting_payment' && $payment->expires_at->isPast()) {
            return $this->move($payment, 'expired', $source);
        }

        return $payment;
    }

    /** Statuses an operator may complete by hand (money has arrived but the automatic rules did not finish it). */
    public const MANUAL_COMPLETABLE = ['detected', 'underpaid', 'expired', 'failed', 'canceled'];

    /**
     * 手動で完了にする (mockup a-tx-detail): the operator confirms a payment with the amount actually received.
     * The fee is charged on that amount, the merchant's receipt and webhook go out as for an automatic completion.
     */
    public function completeManually(Payment $payment): Payment
    {
        $received = BigDecimal::of($payment->received_amount ?: '0');
        if (! in_array($payment->status, self::MANUAL_COMPLETABLE, true) || ! $received->isPositive()) {
            throw new \DomainException('この決済は手動で完了にできません（受取数量がないか、すでに終了しています）。');
        }

        return $this->move($payment, $received->isGreaterThan(BigDecimal::of($payment->crypto_amount)) ? 'overpaid' : 'confirmed', 'admin',
            ['confirmed_at' => now(), 'late_check_until' => null,
                'fee_crypto' => Payment::feeFor((string) $received, (string) $payment->fee_rate, $payment->amount_jpy, $payment->total_jpy)]);
    }

    private function move(Payment $payment, string $status, string $source, array $attrs = []): Payment
    {
        $from = $payment->status;
        if ($status === 'expired') {
            $attrs['late_check_until'] = now()->addHours(self::LATE_WATCH_HOURS);
        }
        $payment->moveTo($status, $source, $attrs);
        if ($from === $status || ! $payment->livemode) {
            return $payment;   // test payments raise no alerts and send no receipts
        }
        $asked = $this->fmt($payment->crypto_amount, $payment);
        $got = $this->fmt($payment->received_amount, $payment);
        match (true) {
            $status === 'underpaid' => $this->alerts->raise('underpaid', $payment, "請求 {$asked} に対し {$got} を受け取りました（不足）"),
            $status === 'overpaid' => $this->alerts->raise('overpaid', $payment, "請求 {$asked} に対し {$got} を受け取りました（超過）"),
            $status === 'expired' && BigDecimal::of($payment->received_amount)->isPositive() => $this->alerts->raise('underpaid', $payment,
                "期限までに不足分が届きませんでした（請求 {$asked}、受取 {$got}）"),
            $status === 'failed' => $this->alerts->raise('tx_failed', $payment, '検知した送金がチェーン上で無効になりました（取り消し、または承認されないまま消失）'),
            default => null,
        };
        if (in_array($status, ['confirmed', 'overpaid'], true)) {
            $this->alerts->resolve($payment, ['delay', 'underpaid'], '決済が完了したため自動で解消');
            app(PaymentLinks::class)->sendReceipt($payment);
        }
        $event = match (true) {
            in_array($status, ['confirmed', 'overpaid'], true) => 'confirmed',
            $status === 'detected' => 'detected',
            default => null,
        };
        if ($event && $payment->merchant?->notifies($event) && $payment->merchant->notifyEmail()) {
            DB::afterCommit(function () use ($payment, $event) {
                try {
                    Mail::to($payment->merchant->notifyEmail())->send(new PaymentNoticeMail($payment, $event));
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }

        return $payment;
    }

    /**
     * An expired payment keeps being watched for LATE_WATCH_HOURS. Only a transfer that can
     * belong to nothing else counts: its own key (SOL reference / unique XRP tag), or exactly
     * the asked amount while no open payment on the address asks the same amount.
     * The payment stays expired; the transfer is recorded, an alert is raised and payment.late_received is sent.
     */
    public function checkLate(Payment $payment): Payment
    {
        if ($payment->status !== 'expired' || ! $payment->late_check_until || $payment->late_check_until->isPast() || ! $payment->pay_to_address) {
            return $payment;
        }
        try {
            $observed = $this->watcher($payment->currency)->incoming($payment);
        } catch (ChainUnavailable) {
            return $payment;
        }
        $known = $payment->transactions()->pluck('tx_hash')->flip();
        $taken = PaymentTransaction::whereIn('tx_hash', array_map(fn ($o) => $o->txHash, $observed))
            ->where('payment_id', '!=', $payment->id)->pluck('tx_hash')->flip();
        $fresh = array_values(array_filter($observed, fn ($o) => ! isset($known[$o->txHash]) && ! isset($taken[$o->txHash]) && $this->after($o, $payment)));
        if (! $this->identifiedByKey($payment)) {
            $asked = BigDecimal::of($payment->crypto_amount);
            $clash = Payment::where('pay_to_address', $payment->pay_to_address)->where('currency', $payment->currency)
                ->whereIn('status', Payment::OPEN)->where('crypto_amount', (string) $asked)->exists();
            $fresh = $clash ? [] : array_values(array_filter($fresh, fn ($o) => BigDecimal::of($o->amount)->isEqualTo($asked)));
        }
        if (! $fresh) {
            return $payment;
        }

        return DB::transaction(function () use ($payment, $fresh) {
            $received = BigDecimal::of($payment->received_amount);
            foreach ($fresh as $o) {
                UnmatchedTransfer::claimed($payment->currency, $o->txHash, $payment->id);
                $payment->transactions()->create(['tx_hash' => $o->txHash, 'amount' => $o->amount, 'from_address' => $o->from,
                    'block_height' => $o->blockHeight, 'confirmations' => $o->confirmations, 'detected_at' => $o->occurredAt ?? now(), 'status' => 'late']);
                $received = $received->plus($o->amount);
            }
            $payment->forceFill(['received_amount' => (string) $received])->save();
            $this->alerts->raise('late_payment', $payment, '期限切れ後に入金を検知しました（受取 '.$this->fmt((string) $received, $payment).'）');
            app(Events::class)->payment($payment, 'payment.late_received');

            return $payment;
        });
    }

    private function fmt(mixed $amount, Payment $payment): string
    {
        return PaymentView::amount($amount, $payment->currency).' '.$payment->currency;
    }

    /** @param list<Observed> $observed @return list<Observed> */
    private function belonging(Payment $payment, array $observed): array
    {
        $taken = PaymentTransaction::whereIn('tx_hash', array_map(fn ($o) => $o->txHash, $observed))
            ->where('payment_id', '!=', $payment->id)->pluck('tx_hash')->flip();
        $observed = array_values(array_filter($observed, fn ($o) => ! isset($taken[$o->txHash])));

        if ($this->identifiedByKey($payment)) {
            return $observed;
        }
        $asked = BigDecimal::of($payment->crypto_amount);
        // Transfers already recorded for this payment stay with it (their confirmations keep updating).
        $recorded = $payment->transactions()->get();
        $have = $recorded->where('status', '!=', 'dropped');
        $known = $recorded->pluck('tx_hash')->flip();
        $mine = array_values(array_filter($observed, fn ($o) => isset($known[$o->txHash])));
        $new = array_values(array_filter($observed, fn ($o) => ! isset($known[$o->txHash]) && $this->after($o, $payment)));

        $exact = array_values(array_filter($new, fn ($o) => BigDecimal::of($o->amount)->isEqualTo($asked)));
        if ($exact && $have->isEmpty()) {
            return [$exact[0]];
        }
        // A top-up of an underpaid payment: a transfer of exactly the missing amount (tails keep it unique).
        if ($have->isNotEmpty()) {
            $missing = $asked->minus($have->reduce(fn (BigDecimal $s, $t) => $s->plus($t->amount), BigDecimal::zero()));
            $topUp = array_values(array_filter($new, fn ($o) => $missing->isPositive() && BigDecimal::of($o->amount)->isEqualTo($missing)));
            if ($topUp) {
                return [...$mine, $topUp[0]];
            }
        }
        $openOnAddress = Payment::where('pay_to_address', $payment->pay_to_address)->where('currency', $payment->currency)
            ->whereIn('status', Payment::OPEN)->count();
        if ($openOnAddress === 1) {
            return array_values(array_filter($observed, fn ($o) => $o->occurredAt !== null ? $this->after($o, $payment) : true));
        }

        return $mine;
    }

    private function after(Observed $o, Payment $payment): bool
    {
        // Block times can lag behind the server clock by a little.
        return $o->occurredAt === null || $o->occurredAt->gte($payment->created_at->copy()->subMinutes(2));
    }

    private function identifiedByKey(Payment $payment): bool
    {
        if ($payment->sol_reference) {
            return true;
        }

        return $payment->destination_tag !== null && Payment::where('pay_to_address', $payment->pay_to_address)
            ->where('destination_tag', $payment->destination_tag)->where('id', '!=', $payment->id)->doesntExist();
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
