<?php

namespace App\Services\Billing;

use App\Mail\BusinessCardOrderMail;
use App\Mail\TerminalOrderMail;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\TerminalOrder;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Payment reminders for unpaid terminal and business card orders, like Dunning for fee invoices (orders are due
 * 7 days after they are placed):
 *  - 2 days before the due date: notice
 *  - the day after the due date: unpaid notice
 *  - due date + 7 days: last reminder (the order stays open; the operator decides what follows, never automatic)
 * Each step is mailed once (remembered in `reminders`); an order found late gets only its latest step.
 */
class OrderDunning
{
    /** step => days relative to the due date, in order */
    public const STEPS = ['due_soon' => -2, 'overdue' => 1, 'final' => 7];

    /** @return int mails sent */
    public function run(): int
    {
        $sent = 0;
        foreach ([TerminalOrder::class, BusinessCardOrder::class] as $model) {
            $model::with('agent')->where('status', 'unpaid')->where('due_on', '<=', today()->addDays(-self::STEPS['due_soon']))->orderBy('id')->get()
                ->each(function (TerminalOrder|BusinessCardOrder $order) use (&$sent) {
                    $step = self::stepFor($order);
                    if ($step && ! isset(($order->reminders ?? [])[$step]) && $this->send($order, $step)) {
                        $sent++;
                    }
                });
        }

        return $sent;
    }

    /** The latest step whose day has come, or null. */
    public static function stepFor(TerminalOrder|BusinessCardOrder $order): ?string
    {
        $current = null;
        foreach (self::STEPS as $step => $days) {
            if (today()->gte($order->due_on->copy()->addDays($days))) {
                $current = $step;
            }
        }

        return $current;
    }

    private function send(TerminalOrder|BusinessCardOrder $order, string $step): bool
    {
        $email = $order->agent?->email;
        $reminders = $order->reminders ?? [];
        // Earlier steps not sent are marked as skipped: one mail per run, never a burst.
        foreach (array_keys(self::STEPS) as $s) {
            if ($s === $step) {
                break;
            }
            $reminders[$s] ??= 'skipped';
        }
        try {
            if ($email) {
                Mail::to($email)->send($order instanceof TerminalOrder ? new TerminalOrderMail($order, $step) : new BusinessCardOrderMail($order, $step));
            }
        } catch (Throwable $e) {
            report($e);

            return false;   // retried on the next run
        }
        $reminders[$step] = now()->toIso8601String();
        // Only while still unpaid: a payment recorded meanwhile is left as it is.
        $order::whereKey($order->id)->where('status', 'unpaid')->update(['reminders' => json_encode($reminders)]);
        AuditLog::record(OrderRefunds::prefix($order).'.reminded', null, $order, null, ['step' => $step, 'mailed' => (bool) $email]);

        return (bool) $email;
    }
}
