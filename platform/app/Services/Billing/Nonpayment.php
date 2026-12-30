<?php

namespace App\Services\Billing;

use App\Mail\AgentMerchantUnpaidMail;
use App\Mail\MerchantStatusMail;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Unpaid platform fees (owner, 2026-12-30): the referring agent presses the merchant for payment; when a fee
 * invoice is still unpaid 2 months after its due date the service is suspended, and after 3 months the contract
 * is terminated. Run daily after the reminders (Dunning).
 *
 *  - Agent notice: once per invoice, when the second reminder to the merchant has gone out (due date + 7 days).
 *  - Suspension: an active merchant becomes suspended, marked as a nonpayment suspension. A merchant the operator
 *    suspended for another reason keeps that reason.
 *  - Lifting: once no unpaid invoice is 2 months past due any more (paid or voided), a nonpayment suspension is
 *    lifted automatically. A suspension made by the operator is never lifted here.
 *  - Termination: final; it is never undone automatically. The online monthly fee stops after the month of
 *    termination. Unpaid invoices stay owed.
 * Invoices are judged by their due date only, so a reissued invoice (new due date) restarts the count.
 */
class Nonpayment
{
    public const SUSPEND_MONTHS = 2;

    public const TERMINATE_MONTHS = 3;

    public const SUSPEND_REASON = '利用料の未納（お支払期限から2か月）';

    public const TERMINATE_REASON = '利用料の未納（お支払期限から3か月）';

    /** @return array{agent_notices: int, suspended: int, resumed: int, terminated: int} */
    public function run(): array
    {
        $out = ['agent_notices' => $this->noticeAgents(), 'suspended' => 0, 'resumed' => 0, 'terminated' => 0];
        $today = today();

        $oldest = FeeInvoice::where('status', 'unpaid')->selectRaw('merchant_id, min(due_on) as due_on')->groupBy('merchant_id')
            ->pluck('due_on', 'merchant_id');
        foreach ($oldest as $merchantId => $due) {
            $due = Carbon::parse($due);
            if ($today->gte($due->copy()->addMonthsNoOverflow(self::TERMINATE_MONTHS))) {
                $out['terminated'] += (int) $this->terminate($merchantId);
            } elseif ($today->gte($due->copy()->addMonthsNoOverflow(self::SUSPEND_MONTHS))) {
                $out['suspended'] += (int) $this->suspend($merchantId);
            }
        }

        // Lift nonpayment suspensions whose invoices are settled.
        Merchant::where('status', 'suspended')->whereNotNull('nonpayment_suspended_at')->pluck('id')
            ->each(function ($id) use ($oldest, $today, &$out) {
                $due = isset($oldest[$id]) ? Carbon::parse($oldest[$id]) : null;
                if (! $due || $today->lt($due->copy()->addMonthsNoOverflow(self::SUSPEND_MONTHS))) {
                    $out['resumed'] += (int) $this->resume($id);
                }
            });

        return $out;
    }

    /** The oldest unpaid invoice of a merchant, for the notices. */
    private function oldestInvoice(int $merchantId): ?FeeInvoice
    {
        return FeeInvoice::with('merchant.agent')->where('merchant_id', $merchantId)->where('status', 'unpaid')->orderBy('due_on')->orderBy('id')->first();
    }

    private function suspend(int $merchantId): bool
    {
        $m = DB::transaction(function () use ($merchantId) {
            $m = Merchant::lockForUpdate()->find($merchantId);
            if (! $m || $m->status !== 'active') {
                return null;
            }
            $m->update(['status' => 'suspended', 'suspend_reason' => self::SUSPEND_REASON, 'nonpayment_suspended_at' => now()]);
            AuditLog::record('merchant.suspended', null, $m, ['status' => 'active'], ['status' => 'suspended'], self::SUSPEND_REASON);

            return $m;
        });
        if (! $m) {
            return false;
        }
        $this->tell($m, true, self::SUSPEND_REASON, 'suspended');

        return true;
    }

    private function resume(int $merchantId): bool
    {
        $m = DB::transaction(function () use ($merchantId) {
            $m = Merchant::lockForUpdate()->find($merchantId);
            if (! $m || $m->status !== 'suspended' || ! $m->nonpayment_suspended_at) {
                return null;
            }
            $m->update(['status' => 'active', 'suspend_reason' => null, 'nonpayment_suspended_at' => null]);
            AuditLog::record('merchant.resumed', null, $m, ['status' => 'suspended'], ['status' => 'active'], '未納の利用料の入金確認');

            return $m;
        });
        if (! $m) {
            return false;
        }
        $this->tell($m, false, '未納の利用料の入金を確認しました。', null);

        return true;
    }

    private function terminate(int $merchantId): bool
    {
        $m = DB::transaction(function () use ($merchantId) {
            $m = Merchant::lockForUpdate()->find($merchantId);
            if (! $m || $m->status === 'terminated') {
                return null;
            }
            $before = $m->status;
            $values = ['status' => 'terminated', 'suspend_reason' => self::TERMINATE_REASON, 'nonpayment_suspended_at' => null, 'terminated_at' => now()];
            if ($m->online_fees_from && ! $m->online_fees_until) {
                $values['online_fees_until'] = today()->toDateString();   // charged up to the month of termination
            }
            $m->update($values);
            AuditLog::record('merchant.terminated', null, $m, ['status' => $before], ['status' => 'terminated'], self::TERMINATE_REASON);

            return $m;
        });
        if (! $m) {
            return false;
        }
        $this->tell($m, 'terminated', self::TERMINATE_REASON, 'terminated');

        return true;
    }

    /** Mails the merchant and, for a suspension or termination, the referring agent. Failures are reported, not retried. */
    private function tell(Merchant $m, bool|string $state, string $reason, ?string $agentKind): void
    {
        try {
            if ($m->email) {
                Mail::to($m->email)->send(new MerchantStatusMail($m, $state, $reason));
            }
        } catch (Throwable $e) {
            report($e);
        }
        $invoice = $agentKind ? $this->oldestInvoice($m->id) : null;
        if ($invoice && $m->agent?->email) {
            try {
                Mail::to($m->agent->email)->send(new AgentMerchantUnpaidMail($invoice, $agentKind));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Asks the referring agent to press the merchant, once per invoice, after the merchant's second reminder. */
    private function noticeAgents(): int
    {
        $sent = 0;
        FeeInvoice::with('merchant.agent')->where('status', 'unpaid')->whereNotNull('reminders->final')->whereNull('reminders->agent')
            ->orderBy('id')->get()
            ->each(function (FeeInvoice $invoice) use (&$sent) {
                $agent = $invoice->merchant?->agent;
                $reminders = $invoice->reminders ?? [];
                if ($agent?->email) {
                    try {
                        Mail::to($agent->email)->send(new AgentMerchantUnpaidMail($invoice, 'overdue'));
                    } catch (Throwable $e) {
                        report($e);

                        return;   // retried on the next run
                    }
                    $sent++;
                }
                $reminders['agent'] = $agent?->email ? now()->toIso8601String() : 'none';
                $invoice->forceFill(['reminders' => $reminders])->save();
                AuditLog::record('fee_invoice.agent_notified', null, $invoice, null, ['agent' => $agent?->code, 'mailed' => (bool) $agent?->email]);
            });

        return $sent;
    }
}
