<?php

namespace App\Services\Billing;

use App\Mail\FeeInvoiceMail;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Reminders for unpaid platform-fee invoices (mockup a-settle "督促の自動化"):
 *  - 7 days before the due date: notice
 *  - the day after the due date: first unpaid notice
 *  - due date + 7 days: second reminder; the invoice shows as 督促中 to the operator
 *  - due date + 30 days: listed for the operator as the warning before the automatic suspension at + 2 months and
 *    termination at + 3 months (Nonpayment)
 * Each step is mailed once. An invoice found late (e.g. paid status fixed afterwards) gets only its
 * latest step, so a merchant never receives several reminders at once.
 */
class Dunning
{
    /** step => days relative to the due date, in order */
    public const STEPS = ['due_soon' => -7, 'overdue' => 1, 'final' => 7];

    public const SUSPEND_REVIEW_DAYS = 30;

    /** @return int mails sent */
    public function run(): int
    {
        $sent = 0;
        FeeInvoice::with('merchant')->where('status', 'unpaid')->where('due_on', '<=', today()->addDays(7))->orderBy('id')->get()
            ->each(function (FeeInvoice $invoice) use (&$sent) {
                $step = self::stepFor($invoice);
                if (! $step || isset(($invoice->reminders ?? [])[$step])) {
                    return;
                }
                if ($this->send($invoice, $step)) {
                    $sent++;
                }
            });

        return $sent;
    }

    /** The latest step whose day has come, or null. */
    public static function stepFor(FeeInvoice $invoice): ?string
    {
        $current = null;
        foreach (self::STEPS as $step => $days) {
            if (today()->gte($invoice->due_on->copy()->addDays($days))) {
                $current = $step;
            }
        }

        return $current;
    }

    private function send(FeeInvoice $invoice, string $step): bool
    {
        $email = $invoice->merchant?->email;
        $reminders = $invoice->reminders ?? [];
        // Earlier steps not sent are marked as skipped: one mail per run, never a burst.
        foreach (array_keys(self::STEPS) as $s) {
            if ($s === $step) {
                break;
            }
            $reminders[$s] ??= 'skipped';
        }
        try {
            if ($email) {
                Mail::to($email)->send(new FeeInvoiceMail($invoice, $step));
            }
        } catch (Throwable $e) {
            report($e);

            return false;   // retried on the next run
        }
        $reminders[$step] = now()->toIso8601String();
        $invoice->forceFill(['reminders' => $reminders])->save();
        AuditLog::record('fee_invoice.reminded', null, $invoice, null, ['step' => $step, 'mailed' => (bool) $email]);

        return (bool) $email;
    }
}
