<?php

namespace App\Services\Billing;

use App\Mail\OrderRefundMail;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\TerminalOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Refunds of orders canceled after their payment (terminal and business card orders). The cancellation marks
 * the order 要返金 (refund_status pending, the paid total) and tells the operator by mail; the operator pays
 * the agent back by bank transfer and records it here (返金済, with the date), which the journal books.
 */
class OrderRefunds
{
    /** Columns to set with a cancellation, from the order as locked in the cancelling transaction. */
    public static function onCancel(TerminalOrder|BusinessCardOrder $locked): array
    {
        return $locked->paid_on ? ['refund_status' => 'pending', 'refund_amount_jpy' => (int) $locked->total_jpy] : [];
    }

    /** Records the refund as paid. False when the order does not wait for a refund (any more). */
    public function markRefunded(TerminalOrder|BusinessCardOrder $order, string $refundedOn, ?string $note, object $by): bool
    {
        $done = DB::transaction(function () use ($order, $refundedOn, $note, $by) {
            $locked = $order::lockForUpdate()->find($order->id);
            if (! $locked || $locked->status !== 'canceled' || $locked->refund_status !== 'pending') {
                return false;
            }
            $locked->update(['refund_status' => 'refunded', 'refunded_on' => $refundedOn, 'refund_note' => $note]);
            AuditLog::record(self::prefix($locked).'.refunded', $by, $locked, ['refund_status' => 'pending'],
                ['refund_status' => 'refunded', 'refunded_on' => $refundedOn, 'refund_amount_jpy' => $locked->refund_amount_jpy], $note);

            return true;
        });
        if ($done) {
            $order->refresh();
        }

        return $done;
    }

    /** Where the operator is told about a refund to make: the business card order address, or support for terminals. */
    public static function address(TerminalOrder|BusinessCardOrder $order): string
    {
        return (string) ($order instanceof BusinessCardOrder ? config('operator.business_card_order_email') : config('operator.refund_notice_email'));
    }

    /** Mails the operator that a refund is due; a mail failure never undoes the cancellation. */
    public function notify(TerminalOrder|BusinessCardOrder $order): bool
    {
        try {
            Mail::to(self::address($order))->send(new OrderRefundMail($order));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function prefix(TerminalOrder|BusinessCardOrder $order): string
    {
        return $order instanceof BusinessCardOrder ? 'business_card_order' : 'terminal_order';
    }
}
