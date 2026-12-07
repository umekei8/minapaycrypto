<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Services\Chain\BitcoinWatcher;
use App\Services\Chain\ChainUnavailable;
use App\Services\Chain\ChainWatcher;
use App\Services\Chain\EthereumWatcher;
use App\Services\Chain\Observed;
use App\Services\Chain\SolanaWatcher;
use App\Services\Chain\XrplWatcher;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reads the chain for one payment and moves it along:
 *   awaiting_payment → detected → confirmed / overpaid
 *   awaiting_payment / detected → underpaid (less than asked; more may follow until expiry)
 *   awaiting_payment / underpaid → expired (checked on chain first)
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

    /** Checks the chain unless it was checked less than $interval seconds ago. */
    public function check(Payment $payment, string $source, int $interval = 0): Payment
    {
        if (! in_array($payment->status, self::MONITORED, true)
            || ($interval > 0 && $payment->last_checked_at && $payment->last_checked_at->gt(now()->subSeconds($interval)))) {
            return $payment;
        }
        $payment->forceFill(['last_checked_at' => now()])->save();
        try {
            $observed = $this->watcher($payment->currency)->incoming($payment);
        } catch (ChainUnavailable $e) {
            Log::warning("Chain check skipped for {$payment->public_id}: ".$e->getMessage());

            return $this->expireIfDue($payment, $source, nothingSeen: false);
        }

        return DB::transaction(function () use ($payment, $observed, $source) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! in_array($payment->status, self::MONITORED, true)) {
                return $payment;
            }
            foreach ($this->belonging($payment, $observed) as $o) {
                PaymentTransaction::updateOrCreate(
                    ['payment_id' => $payment->id, 'tx_hash' => $o->txHash],
                    ['amount' => $o->amount, 'from_address' => $o->from, 'block_height' => $o->blockHeight,
                        'confirmations' => $o->confirmations, 'detected_at' => $o->occurredAt ?? now(),
                        'status' => $o->confirmations >= $payment->required_confirmations ? 'confirmed' : 'pending'],
                );
            }

            return $this->advance($payment, $source);
        });
    }

    private function advance(Payment $payment, string $source): Payment
    {
        $txs = $payment->transactions()->get();
        if ($txs->isEmpty()) {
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
                $attrs + ['confirmed_at' => now()]);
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

    private function move(Payment $payment, string $status, string $source, array $attrs = []): Payment
    {
        $payment->moveTo($status, $source, $attrs);

        return $payment;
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
        $exact = array_values(array_filter($observed, fn ($o) => BigDecimal::of($o->amount)->isEqualTo($asked)
            && $this->after($o, $payment)));
        if ($exact) {
            return [$exact[0]];
        }
        $openOnAddress = Payment::where('pay_to_address', $payment->pay_to_address)->where('currency', $payment->currency)
            ->whereIn('status', Payment::OPEN)->count();
        if ($openOnAddress === 1) {
            return array_values(array_filter($observed, fn ($o) => $o->occurredAt !== null ? $this->after($o, $payment) : true));
        }

        return [];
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
            'ETH', 'JPYC' => EthereumWatcher::class,
            'SOL' => SolanaWatcher::class,
        });
    }
}
