<?php

namespace App\Services\Agents;

use App\Mail\AgentJoinFeeMail;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRankHistory;
use App\Models\AuditLog;
use App\Models\TaxRate;
use App\Services\Billing\FeeBilling;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * 代理店加盟金: issued when an agent is registered on a rank with a join fee (or later by the operator),
 * paid by bank transfer. Payment fixes the referrer's reward (mockup g-refer: 相手の加盟金 × 自分のランクの料率).
 */
class JoinFees
{
    public const DUE_DAYS = 14;

    /** Shown when a request lost a race with another one (the screen was out of date). */
    public const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

    public function __construct(private FeeBilling $billing) {}

    /** What prevents issuing an invoice for the agent now. */
    public function blockers(Agent $agent): array
    {
        $out = [];
        if ($this->amountFor($agent) <= 0) {
            $out[] = 'このランクの加盟金は0円です。';
        }
        if (AgentJoinFee::where('agent_id', $agent->id)->where('status', '!=', 'void')->exists()) {
            $out[] = '加盟金の請求書は発行済みです。';
        }
        if (in_array('', array_map(fn ($v) => trim((string) $v), $this->billing->issuer()), true)) {
            $out[] = '請求書の発行元（利用料の月次請求 → 発行元）が未登録です。';
        }
        if (! TaxRate::inForceOn(today())->exists()) {
            $out[] = '消費税率が未登録です。';
        }

        return $out;
    }

    public function amountFor(Agent $agent): int
    {
        return (int) ($agent->rank->termsOn()?->join_fee ?? 0);
    }

    public function issue(Agent $agent, object $by): ?AgentJoinFee
    {
        if ($this->blockers($agent)) {
            return null;
        }
        $rate = (string) TaxRate::inForceOn(today())->first()->rate;
        $amount = $this->amountFor($agent);
        $fee = DB::transaction(function () use ($agent, $by, $rate, $amount) {
            $fee = AgentJoinFee::create([
                'number' => AgentJoinFee::nextNumber(), 'agent_id' => $agent->id, 'rank' => ['code' => $agent->rank->code, 'name' => $agent->rank->name],
                'amount_jpy' => $amount, 'tax_rate' => $rate, 'tax_jpy' => Settlements::includedTax($amount, $rate), 'issuer' => $this->billing->issuer(),
                'issued_on' => today(), 'due_on' => today()->addDays(self::DUE_DAYS), 'referrer_agent_id' => $agent->referrer_agent_id,
            ]);
            AuditLog::record('agent_join_fee.issued', $by, $fee, null, ['agent' => $agent->code, 'amount_jpy' => $amount]);

            return $fee;
        });
        $this->mail($fee);

        return $fee;
    }

    /**
     * Records the payment and fixes the referral reward at the rate of the referrer's rank in force on the paid
     * date (rank history). An agent waiting for this payment becomes active and its owner gets the password-setup
     * e-mail. Returns false, changing nothing, when the invoice is no longer unpaid (paid or voided meanwhile).
     */
    public function markPaid(AgentJoinFee $fee, string $paidOn, ?string $note, object $by): bool
    {
        $done = DB::transaction(function () use ($fee, $paidOn, $note, $by) {
            $fee = AgentJoinFee::lockForUpdate()->find($fee->id);
            if (! $fee || $fee->status !== 'unpaid') {
                return false;
            }
            $rank = $fee->referrer ? AgentRankHistory::rankAt($fee->referrer, Carbon::parse($paidOn)->toDateString()) : null;
            $rate = $fee->referrer ? (string) ($rank?->termsOn($paidOn)?->referral_rate ?? '0') : null;
            $fee->update(['status' => 'paid', 'paid_on' => $paidOn, 'payment_note' => $note, 'referral_rate' => $rate,
                'referral_amount' => $rate === null ? null : (int) (string) BigDecimal::of($fee->amount_jpy)->multipliedBy($rate)->toScale(0, RoundingMode::Down)]);
            AuditLog::record('agent_join_fee.paid', $by, $fee, ['status' => 'unpaid'], ['status' => 'paid', 'paid_on' => $paidOn, 'referral_amount' => $fee->referral_amount]);

            return true;
        });
        if (! $done) {
            return false;
        }
        $fee->refresh();
        $this->activate($fee->agent()->first(), $by, '加盟金の入金確認');

        return true;
    }

    /** Voids an unpaid invoice. Returns false, changing nothing, when it is no longer unpaid. */
    public function void(AgentJoinFee $fee, string $reason, object $by): bool
    {
        return DB::transaction(function () use ($fee, $reason, $by) {
            $fee = AgentJoinFee::lockForUpdate()->find($fee->id);
            if (! $fee || $fee->status !== 'unpaid') {
                return false;
            }
            $fee->update(['status' => 'void', 'voided_at' => now()]);
            AuditLog::record('agent_join_fee.voided', $by, $fee, ['status' => 'unpaid'], ['status' => 'void'], $reason);

            return true;
        });
    }

    /** Starts an agent that waits for its join fee: active status and the owner's invitation. Returns whether the mail went out. */
    public function activate(Agent $agent, object $by, string $reason): bool
    {
        $started = DB::transaction(function () use ($agent, $by, $reason) {
            $locked = Agent::lockForUpdate()->find($agent->id);
            if (! $locked || $locked->status !== 'awaiting_fee') {
                return false;
            }
            $locked->update(['status' => 'active', 'activated_at' => now()]);
            AuditLog::record('agent.activated', $by, $locked, ['status' => 'awaiting_fee'], ['status' => 'active'], $reason);

            return true;
        });
        if (! $started) {
            return false;
        }
        $agent->refresh();
        $owner = $agent->users()->where('role', 'owner')->orderBy('id')->first();
        if (! $owner) {
            return false;
        }

        return app(Welcome::class)->send($agent, $owner);
    }

    public function mail(AgentJoinFee $fee): bool
    {
        try {
            Mail::to($fee->agent->email)->send(new AgentJoinFeeMail($fee));
            $fee->forceFill(['mailed_at' => now()])->save();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
