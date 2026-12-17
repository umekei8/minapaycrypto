<?php

namespace App\Services\Payments;

use App\Mail\RefundNoticeMail;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Webhooks\Events;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Refund records, from the portal or the API: created, edited (changes logged) and canceled
 * (never deleted). The records of a payment cannot add up to more than it was worth.
 */
class RefundRecords
{
    /** Payments that received money and can have refunds recorded. */
    public const REFUNDABLE = ['confirmed', 'overpaid', 'underpaid', 'expired'];

    public function __construct(private Events $events) {}

    public static function refundable(Payment $p): bool
    {
        return in_array($p->status, self::REFUNDABLE, true) && $p->received_amount !== null && BigDecimal::of($p->received_amount)->isPositive();
    }

    /** Most the records may total, in yen: the payment total, or what an overpayment was worth at its rate. */
    public static function cap(Payment $p): int
    {
        $cap = (int) $p->total_jpy;
        if ($p->status === 'overpaid' && $p->received_amount !== null && $p->rate_jpy !== null) {
            $cap = max($cap, (int) (string) BigDecimal::of($p->received_amount)->multipliedBy($p->rate_jpy)->toScale(0, RoundingMode::Down));
        }

        return $cap;
    }

    /** Yen still free for records on this payment. */
    public static function left(Payment $p, ?Refund $except = null): int
    {
        $used = (int) Refund::anyMode()->where('payment_id', $p->id)->where('status', '!=', 'canceled')
            ->when($except, fn ($q) => $q->where('id', '!=', $except->id))->sum('amount_jpy');

        return self::cap($p) - $used;
    }

    /** @param  array<string, mixed>  $data  validated columns */
    public function create(Payment $payment, array $data, MerchantUser|ApiKey $actor): Refund
    {
        return DB::transaction(function () use ($payment, $data, $actor) {
            $payment = Payment::anyMode()->whereKey($payment->id)->lockForUpdate()->first();   // one record at a time per payment
            if (! self::refundable($payment)) {   // checked on the locked row
                throw new PaymentException('payment_not_refundable', '送金を受け取った決済（確定・過剰入金・不足入金・期限切れ）だけ、返金を記録できます。', 409);
            }
            $this->ensureFits($payment, (int) $data['amount_jpy']);
            $refund = Refund::create($data + [
                'public_id' => Refund::nextId(), 'payment_id' => $payment->id, 'merchant_id' => $payment->merchant_id, 'livemode' => (bool) $payment->livemode,
                'created_by' => $actor instanceof MerchantUser ? $actor->id : null, 'api_key_id' => $actor instanceof ApiKey ? $actor->id : null,
            ]);
            Refund::syncPaymentStatus($payment);
            AuditLog::record('refund.created', $actor, $refund, null, ['status' => $refund->status, 'amount_jpy' => $refund->amount_jpy]);
            $this->events->refund($refund, 'refund.created');
            $this->notifyCustomer($refund);

            return $refund;
        });
    }

    /** @param  array<string, mixed>  $data  the columns to change */
    public function update(Refund $refund, array $data, MerchantUser|ApiKey $actor): Refund
    {
        return DB::transaction(function () use ($refund, $data, $actor) {
            $payment = Payment::anyMode()->whereKey($refund->payment_id)->lockForUpdate()->first();
            $refund = Refund::anyMode()->whereKey($refund->id)->first();
            if ($refund->status === 'canceled') {
                throw new PaymentException('refund_canceled', '取り消した返金記録は変更できません。', 409);
            }
            if (isset($data['amount_jpy'])) {
                $this->ensureFits($payment, (int) $data['amount_jpy'], $refund);
            }
            $before = $refund->only(array_keys($data));
            $refund->update($data);
            $after = $refund->fresh()->only(array_keys($data));
            $changed = array_keys(array_filter($after, fn ($v, $k) => self::differs($v, $before[$k]), ARRAY_FILTER_USE_BOTH));
            if ($changed) {
                AuditLog::record('refund.updated', $actor, $refund,
                    array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
                $this->events->refund($refund, 'refund.updated');
            }
            Refund::syncPaymentStatus($payment);
            $this->notifyCustomer($refund);

            return $refund;
        });
    }

    /** The refund notice, once, when a live record is done and asks for it and the customer's address is known. */
    private function notifyCustomer(Refund $refund): void
    {
        $email = $refund->payment->customer_email;
        if (! $refund->notify_customer || $refund->status !== 'done' || $refund->customer_notified_at || ! $refund->livemode || ! $email) {
            return;
        }
        $refund->forceFill(['customer_notified_at' => now()])->saveQuietly();
        DB::afterCommit(function () use ($refund, $email) {
            try {
                Mail::to($email)->locale($refund->payment?->locale ?? 'ja')->send(new RefundNoticeMail($refund));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function cancel(Refund $refund, string $reason, MerchantUser|ApiKey $actor): Refund
    {
        return DB::transaction(function () use ($refund, $reason, $actor) {
            $payment = Payment::anyMode()->whereKey($refund->payment_id)->lockForUpdate()->first();
            $refund = Refund::anyMode()->whereKey($refund->id)->first();
            if ($refund->status === 'canceled') {
                throw new PaymentException('refund_canceled', 'この返金記録はすでに取り消されています。', 409);
            }
            $before = $refund->status;
            $refund->update(['status' => 'canceled', 'cancel_reason' => $reason]);
            AuditLog::record('refund.canceled', $actor, $refund, ['status' => $before], ['status' => 'canceled'], $reason);
            $this->events->refund($refund, 'refund.canceled');
            Refund::syncPaymentStatus($payment);

            return $refund;
        });
    }

    private function ensureFits(Payment $payment, int $amount, ?Refund $except = null): void
    {
        $left = self::left($payment, $except);
        if ($amount > $left) {
            throw new PaymentException('refund_exceeds_payment',
                '返金記録の合計が決済額を超えます。この決済に記録できるのは、あと ¥'.number_format(max($left, 0)).' までです。', 422);
        }
    }

    private static function differs(mixed $a, mixed $b): bool
    {
        return is_array($a) || is_array($b) ? $a != $b : (string) $a !== (string) $b;
    }
}
