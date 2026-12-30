<?php

namespace App\Services\Agents;

use App\Mail\AgentSettlementMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\FeeInvoice;
use App\Models\MerchantInitialFee;
use App\Models\AgentSettlement;
use App\Models\MonthClose;
use App\Models\TerminalShipment;
use App\Services\Billing\FeeBilling;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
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
        // Months are confirmed in order once the first one was: confirming a later month closes the earlier ones.
        $last = Rewards::lastConfirmed();
        $previous = MonthClose::range($period)[0]->copy()->subMonthNoOverflow()->format('Y-m');
        if ($last !== null && $previous > $last && $this->pending($previous)->isNotEmpty()) {
            $out[] = MonthClose::label($previous).'分が未確定です。先に確定してください。';
        }

        return $out;
    }

    /**
     * Agents to settle: registered before the end of the period, not settled yet, with rewards or a monthly fee
     * (an agent not activated by then owes no fee, see Rewards::monthlyFee). Nothing is pending in a month up to
     * the latest confirmed one: what is registered there later is carried into the first open month.
     */
    public function pending(string $period)
    {
        if (Rewards::isClosed($period)) {
            return collect();
        }
        [, $end] = MonthClose::range($period);
        $done = AgentSettlement::where('period', $period)->pluck('agent_id');

        return Agent::with('rank')->where('created_at', '<', $end)->whereNotIn('id', $done)->orderBy('code')->get()
            ->map(fn (Agent $a) => ['agent' => $a, 'r' => $this->rewards->forMonth($a, $period)])
            ->filter(fn ($x) => $x['r']['total'] !== 0 || $x['r']['monthly_fee'] !== 0)->values();
    }

    /**
     * Confirms the statements of every pending agent and stamps the shipments and join fees they include.
     * A second confirmation running at the same time (double click) fails as a whole with AlreadyConfirmed.
     *
     * @return list<AgentSettlement>
     *
     * @throws AlreadyConfirmed
     */
    public function confirm(string $period, AdminUser $by): array
    {
        if ($this->blockers($period)) {
            throw new \RuntimeException('The period cannot be confirmed yet.');
        }
        $issuer = $this->billing->issuer();
        $taxRate = $this->billing->taxRateFor($period);
        try {
            $created = DB::transaction(function () use ($period, $by, $issuer, $taxRate) {
                $out = [];
                foreach ($this->pending($period) as ['agent' => $agent, 'r' => $r]) {
                    $kind = $r['net'] > 0 ? 'payout' : ($r['net'] < 0 ? 'invoice' : 'none');
                    $s = AgentSettlement::create([
                        'number' => AgentSettlement::nextNumber($period), 'agent_id' => $agent->id, 'period' => $period,
                        'rank' => ['code' => $r['rank']?->code, 'name' => $r['rank']?->name],
                        'terminal_amount' => $r['terminal']['amount'], 'continuing_amount' => $r['continuing']['amount'],
                        'referral_amount' => $r['referral']['amount'], 'monthly_fee' => $r['monthly_fee'], 'net' => $r['net'],
                        'kind' => $kind, 'details' => $this->details($r) + ['tax_rate' => $taxRate, 'agent_registration_number' => $agent->invoice_registration_number],
                        'issuer' => $issuer, 'bank' => $kind === 'payout' ? $agent->bank_account : null,
                        'issued_on' => today()->toDateString(), 'due_on' => self::dueOn($period),
                        'status' => $kind === 'none' ? 'none' : 'unpaid', 'confirmed_by' => $by->id,
                    ]);
                    // Stamp what this settlement pays; a row stamped meanwhile by another confirmation aborts this one.
                    $referral = $r['referral']['rows']->groupBy(fn ($f) => $f['kind'] ?? 'join');
                    foreach ([[TerminalShipment::class, $r['terminal']['rows']], [AgentJoinFee::class, $referral->get('join', collect())],
                        [MerchantInitialFee::class, $referral->get('online_initial', collect())], [FeeInvoice::class, $referral->get('online_monthly', collect())]] as [$model, $rows]) {
                        $ids = $rows->pluck('id')->all();
                        if ($ids && $model::whereIn('id', $ids)->whereNull('agent_settlement_id')->update(['agent_settlement_id' => $s->id]) !== count($ids)) {
                            throw new AlreadyConfirmed;
                        }
                    }
                    $out[] = $s;
                }

                return $out;
            });
        } catch (UniqueConstraintViolationException) {
            throw new AlreadyConfirmed;
        }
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
                'shipment' => $t['number'], 'shipped_on' => $t['date']->toDateString(),
                'merchant' => $t['merchant_code'].' '.$t['merchant_name'], 'merchant_id' => $t['merchant_id'],
                'merchant_code' => $t['merchant_code'], 'merchant_name' => $t['merchant_name'], 'rank' => $t['rank'],
                'units' => $t['units'], 'unit' => $t['unit'], 'amount' => $t['amount'], 'carried' => $t['carried'],
            ])->values()->all(),
            'continuing' => $r['continuing']['rows']->map(fn ($c) => [
                'merchant' => $c['merchant_code'].' '.$c['merchant_name'], 'merchant_id' => $c['merchant_id'],
                'merchant_code' => $c['merchant_code'], 'merchant_name' => $c['merchant_name'], 'count' => $c['count'],
                'yen' => $c['yen'], 'rate' => $c['rate'], 'amount' => $c['amount'],
            ])->values()->all(),
            'referral' => $r['referral']['rows']->map(fn ($f) => [
                'join_fee' => $f['number'], 'paid_on' => $f['date']->toDateString(), 'agent' => $f['agent_code'].' '.$f['agent_name'],
                'base' => $f['base'], 'rate' => $f['rate'], 'amount' => $f['amount'], 'carried' => $f['carried'], 'kind' => $f['kind'] ?? 'join',
            ])->values()->all(),
        ];
    }
}
