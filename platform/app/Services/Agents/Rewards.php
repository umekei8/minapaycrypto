<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\BusinessCardOrder;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;

/**
 * Agent rewards of a month (tax-inclusive, as the rank terms are), computed from the formulas in the spec (報酬・キャッシュバックの計算):
 *  - terminal sales: terminals shipped to merchants (shipment registered) in the month × the rank's reward per unit;
 *  - continuing: referred merchants' completed payments of the month (refunded ones included), each converted
 *    to yen at its own payment rate (received qty × applied rate, yen truncated), × the rank's rate, truncated per merchant;
 *  - referral: join fees of referred agents paid in the month, at the reward fixed on payment (JoinFees::markPaid);
 *  - the month's monthly fee (tax-inclusive) is deducted.
 * The rank's terms in force on each event's date apply. Settlements (Settlements) freeze these figures at the close.
 */
class Rewards
{
    public function forMonth(Agent $agent, string $period): array
    {
        [$from, $to] = MonthClose::range($period);
        $rank = $agent->rank;
        $termsOn = fn ($date) => $rank->terms()->inForceOn($date)->first();

        $shipments = TerminalShipment::with('merchant')->where('agent_id', $agent->id)->where('status', 'shipped')
            ->where('shipped_on', '>=', $from->toDateString())->where('shipped_on', '<', $to->toDateString())->orderBy('shipped_on')->get();
        $terminalRows = $shipments->map(function ($s) use ($termsOn) {
            $unit = (int) ($termsOn($s->shipped_on)?->terminal_reward ?? 0);

            return ['shipment' => $s, 'units' => $s->quantity, 'unit' => $unit, 'amount' => $unit * $s->quantity];
        });

        $merchants = $agent->merchants()->get(['id', 'code', 'store_name'])->keyBy('id');
        $payments = Payment::whereIn('merchant_id', $merchants->keys()->all() ?: [0])->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)->get(['merchant_id', 'received_amount', 'rate_jpy', 'confirmed_at']);
        $groups = [];
        foreach ($payments as $p) {
            $rate = (string) ($termsOn($p->confirmed_at->toDateString())?->continuing_rate ?? '0');
            $key = $p->merchant_id.'|'.$rate;
            $groups[$key] ??= ['merchant' => $merchants[$p->merchant_id], 'rate' => $rate, 'count' => 0, 'yen' => 0];
            $groups[$key]['count']++;
            $groups[$key]['yen'] += self::yen((string) $p->received_amount, (string) $p->rate_jpy);
        }
        $continuingRows = collect($groups)->map(fn ($g) => $g + [
            'amount' => (int) (string) BigDecimal::of($g['yen'])->multipliedBy($g['rate'])->toScale(0, RoundingMode::Down),
        ])->sortBy(fn ($g) => $g['merchant']->code)->values();

        $referralRows = AgentJoinFee::with('agent:id,code,company')->where('referrer_agent_id', $agent->id)->where('status', 'paid')
            ->where('paid_on', '>=', $from->toDateString())->where('paid_on', '<', $to->toDateString())->orderBy('paid_on')->orderBy('id')->get()
            ->map(fn (AgentJoinFee $f) => ['fee' => $f, 'amount' => (int) $f->referral_amount]);

        $monthTerms = $termsOn($from->toDateString());
        $terminal = (int) $terminalRows->sum('amount');
        $continuing = (int) $continuingRows->sum('amount');
        $referral = (int) $referralRows->sum('amount');
        // No fee for months that ended before the agent was registered.
        $monthlyFee = $agent->created_at && $agent->created_at->gte($to) ? 0 : (int) ($monthTerms?->monthly_fee ?? 0);
        $total = $terminal + $continuing + $referral;

        return [
            'period' => $period, 'rank' => $rank, 'terms' => $monthTerms,
            'terminal' => ['rows' => $terminalRows, 'units' => (int) $terminalRows->sum('units'), 'amount' => $terminal],
            'continuing' => ['rows' => $continuingRows, 'count' => (int) $continuingRows->sum('count'), 'yen' => (int) $continuingRows->sum('yen'), 'amount' => $continuing],
            'referral' => ['rows' => $referralRows, 'amount' => $referral],
            'monthly_fee' => $monthlyFee, 'total' => $total, 'net' => $total - $monthlyFee,
            'billing' => $this->billing($agent, $from, $to),
        ];
    }

    /**
     * What the operator billed the agent in the month (terminal orders, business cards, join fees), paid by bank
     * transfer and not offset against the rewards. A cancellation does not erase the charge: it adds a minus line
     * on the day it was canceled, so a charge canceled the same day nets to zero on that day.
     *
     * @return array{rows: list<array{date: Carbon, kind: string, number: string, label: string, amount: int}>, billed: int, canceled: int, net: int}
     */
    public function billing(Agent $agent, Carbon $from, Carbon $to): array
    {
        $in = fn ($d) => $d && $d->gte($from) && $d->lt($to);
        $rows = [];
        $add = function ($billedOn, $canceledOn, string $kind, string $number, string $label, int $amount, string $reason = '') use (&$rows, $in) {
            if ($in($billedOn)) {
                $rows[] = ['date' => $billedOn, 'kind' => $kind, 'number' => $number, 'label' => $label, 'amount' => $amount];
            }
            if ($in($canceledOn)) {
                $rows[] = ['date' => $canceledOn, 'kind' => $kind, 'number' => $number, 'label' => '取消：'.$label.($reason !== '' ? '（'.$reason.'）' : ''), 'amount' => -$amount];
            }
        };
        $orders = TerminalOrder::where('agent_id', $agent->id)->where(fn ($q) => $q->whereBetween('created_at', [$from, $to])->orWhereBetween('canceled_at', [$from, $to]))->get();
        foreach ($orders as $o) {
            $add($o->created_at, $o->canceled_at, '端末', $o->number, '決済端末 '.$o->quantity.'台', (int) $o->total_jpy, (string) $o->cancel_reason);
        }
        $cards = BusinessCardOrder::where('agent_id', $agent->id)->where(fn ($q) => $q->whereBetween('created_at', [$from, $to])->orWhereBetween('canceled_at', [$from, $to]))->get();
        foreach ($cards as $c) {
            $add($c->created_at, $c->canceled_at, '名刺', $c->number, '名刺 '.$c->quantity.'個', (int) $c->total_jpy, (string) $c->cancel_reason);
        }
        $fees = AgentJoinFee::where('agent_id', $agent->id)->where(fn ($q) => $q->whereBetween('issued_on', [$from->toDateString(), $to->toDateString()])->orWhereBetween('voided_at', [$from, $to]))->get();
        foreach ($fees as $f) {
            $add($f->issued_on->copy()->startOfDay(), $f->voided_at, '加盟金', $f->number, '加盟金（'.($f->rank['code'] ?? '').'）', (int) $f->amount_jpy);
        }
        // Same day: the charge first, then its cancellation.
        usort($rows, fn ($a, $b) => [$a['date']->toDateString(), $a['number'], $a['amount'] < 0] <=> [$b['date']->toDateString(), $b['number'], $b['amount'] < 0]);
        $billed = array_sum(array_map(fn ($r) => max($r['amount'], 0), $rows));
        $canceled = array_sum(array_map(fn ($r) => min($r['amount'], 0), $rows));

        return ['rows' => $rows, 'billed' => $billed, 'canceled' => $canceled, 'net' => $billed + $canceled];
    }

    /** Yen value of a completed payment at its own rate, truncated. */
    public static function yen(string $qty, string $rate): int
    {
        return (int) (string) BigDecimal::of($qty)->multipliedBy($rate === '' ? '0' : $rate)->toScale(0, RoundingMode::Down);
    }

    /** The current month and the previous ones, newest first ("2026-12", …). */
    public static function periods(int $count = 12): array
    {
        $m = Carbon::now()->startOfMonth();
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $m->copy()->subMonthsNoOverflow($i)->format('Y-m');
        }

        return $out;
    }
}
