<?php

namespace App\Services\Agents;

use App\Mail\AgentJoinFeeMail;
use App\Models\AgentJoinFee;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Reminders for unpaid join fee invoices, like Billing\Dunning for fee invoices:
 *  - 3 days before the due date: notice
 *  - the day after the due date: unpaid notice
 *  - due date + 7 days: last reminder; the invoice shows as 督促中 to the operator, who decides what follows
 *    (registration is never cancelled automatically)
 * Each step is mailed once; an invoice found late gets only its latest step.
 */
class JoinFeeDunning
{
    /** step => days relative to the due date, in order */
    public const STEPS = ['due_soon' => -3, 'overdue' => 1, 'final' => 7];

    /** @return int mails sent */
    public function run(): int
    {
        $sent = 0;
        AgentJoinFee::with('agent')->where('status', 'unpaid')->where('due_on', '<=', today()->addDays(-self::STEPS['due_soon']))->orderBy('id')->get()
            ->each(function (AgentJoinFee $fee) use (&$sent) {
                $step = self::stepFor($fee);
                if ($step && ! isset(($fee->reminders ?? [])[$step]) && $this->send($fee, $step)) {
                    $sent++;
                }
            });

        return $sent;
    }

    /** The latest step whose day has come, or null. */
    public static function stepFor(AgentJoinFee $fee): ?string
    {
        $current = null;
        foreach (self::STEPS as $step => $days) {
            if (today()->gte($fee->due_on->copy()->addDays($days))) {
                $current = $step;
            }
        }

        return $current;
    }

    private function send(AgentJoinFee $fee, string $step): bool
    {
        $email = $fee->agent?->email;
        $reminders = $fee->reminders ?? [];
        // Earlier steps not sent are marked as skipped: one mail per run, never a burst.
        foreach (array_keys(self::STEPS) as $s) {
            if ($s === $step) {
                break;
            }
            $reminders[$s] ??= 'skipped';
        }
        try {
            if ($email) {
                Mail::to($email)->send(new AgentJoinFeeMail($fee, $step));
            }
        } catch (Throwable $e) {
            report($e);

            return false;   // retried on the next run
        }
        $reminders[$step] = now()->toIso8601String();
        $fee->forceFill(['reminders' => $reminders])->save();
        AuditLog::record('agent_join_fee.reminded', null, $fee, null, ['step' => $step, 'mailed' => (bool) $email]);

        return (bool) $email;
    }
}
