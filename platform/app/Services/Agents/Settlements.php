<?php

namespace App\Services\Agents;

use App\Mail\AgentSettlementMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentSettlement;
use App\Models\MonthClose;
use App\Services\Billing\FeeBilling;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * 代理店精算 (owner, 2026-12): closed at month end and settled at the end of the next month.
 * All agent amounts are tax-inclusive. The month's monthly fee is deducted from the same month's rewards; when the fee
 * is larger, the shortfall is invoiced. No withholding tax, for individuals as for companies.
 */
class Settlements
{
    public function __construct(private Rewards $rewards, private FeeBilling $billing) {}

    /** End of the month after the period (支払日／支払期限). */
    public static function dueOn(string $period): string
    {
        return MonthClose::range($period)[1]->copy()->endOfMonth()->toDateString();
    }

    /** What still prevents confirming the period. */
    public function blockers(string $period): array
    {
        $out = [];
        [, $end] = MonthClose::range($period);
        if ($end->isFuture()) {
            $out[] = MonthClose::label($period).'はまだ終わっていません（月末締め）。';
        }
        foreach ($this->billing->issuer() as $k => $v) {
            if (trim((string) $v) === '') {
                $out[] = '発行元：'.FeeBilling::ISSUER_FIELDS[$k].'が未設定です（「利用料・請求書」の発行元設定）。';
            }
        }
        if (! $this->billing->taxRateFor($period)) {
            $out[] = '対象月の消費税率がマスタにありません。';
        }

        return $out;
    }

    /** Agents to settle: registered before the end of the period, started (not waiting for the join fee), not settled yet, with rewards or a monthly fee. */
    public function pending(string $period)
    {
        [, $end] = MonthClose::range($period);
        $done = AgentSettlement::where('period', $period)->pluck('agent_id');

        return Agent::with('rank')->where('created_at', '<', $end)->where('status', '!=', 'awaiting_fee')->whereNotIn('id', $done)->orderBy('code')->get()
            ->map(fn (Agent $a) => ['agent' => $a, 'r' => $this->rewards->forMonth($a, $period)])
            ->filter(fn ($x) => $x['r']['total'] !== 0 || $x['r']['monthly_fee'] !== 0)->values();
    }

    /**
     * Confirms the statements of every pending agent.
     *
     * @return list<AgentSettlement>
     */
    public function confirm(string $period, AdminUser $by): array
    {
        if ($this->blockers($period)) {
            throw new \RuntimeException('The period cannot be confirmed yet.');
        }
        $issuer = $this->billing->issuer();
        $taxRate = $this->billing->taxRateFor($period);
        $created = DB::transaction(function () use ($period, $by, $issuer, $taxRate) {
            $out = [];
            foreach ($this->pending($period) as ['agent' => $agent, 'r' => $r]) {
                $kind = $r['net'] > 0 ? 'payout' : ($r['net'] < 0 ? 'invoice' : 'none');
                $out[] = AgentSettlement::create([
                    'number' => AgentSettlement::nextNumber($period), 'agent_id' => $agent->id, 'period' => $period,
                    'rank' => ['code' => $r['rank']->code, 'name' => $r['rank']->name],
                    'terminal_amount' => $r['terminal']['amount'], 'continuing_amount' => $r['continuing']['amount'],
                    'referral_amount' => $r['referral']['amount'], 'monthly_fee' => $r['monthly_fee'], 'net' => $r['net'],
                    'kind' => $kind, 'details' => $this->details($r) + ['tax_rate' => $taxRate, 'agent_registration_number' => $agent->invoice_registration_number],
                    'issuer' => $issuer, 'bank' => $kind === 'payout' ? $agent->bank_account : null,
                    'issued_on' => today()->toDateString(), 'due_on' => self::dueOn($period),
                    'status' => $kind === 'none' ? 'none' : 'unpaid', 'confirmed_by' => $by->id,
                ]);
            }

            return $out;
        });
        foreach ($created as $s) {
            $this->mail($s);
        }

        return $created;
    }

    public function mail(AgentSettlement $s): bool
    {
        try {
            Mail::to($s->agent->email)->send(new AgentSettlementMail($s));
            $s->forceFill(['notified_at' => now()])->save();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Consumption tax included in a tax-inclusive amount, truncated. */
    public static function includedTax(int $amount, string $rate): int
    {
        return (int) (string) BigDecimal::of($amount)->multipliedBy($rate)
            ->dividedBy(BigDecimal::of($rate)->plus(1), 0, RoundingMode::Down);
    }

    private function details(array $r): array
    {
        return [
            'terminal' => $r['terminal']['rows']->map(fn ($t) => [
                'shipment' => $t['shipment']->number, 'shipped_on' => $t['shipment']->shipped_on->toDateString(),
                'merchant' => $t['shipment']->merchant->code.' '.$t['shipment']->merchant->store_name,
                'units' => $t['units'], 'unit' => $t['unit'], 'amount' => $t['amount'],
            ])->values()->all(),
            'continuing' => $r['continuing']['rows']->map(fn ($c) => [
                'merchant' => $c['merchant']->code.' '.$c['merchant']->store_name, 'count' => $c['count'],
                'yen' => $c['yen'], 'rate' => $c['rate'], 'amount' => $c['amount'],
            ])->values()->all(),
            'referral' => $r['referral']['rows']->map(fn ($f) => [
                'join_fee' => $f['fee']->number, 'paid_on' => $f['fee']->paid_on->toDateString(), 'agent' => $f['fee']->agent->code.' '.$f['fee']->agent->company,
                'base' => $f['fee']->amount_jpy, 'rate' => (string) $f['fee']->referral_rate, 'amount' => $f['amount'],
            ])->values()->all(),
        ];
    }
}
