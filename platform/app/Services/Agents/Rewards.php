<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\MonthClose;
use App\Models\Payment;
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
        ];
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
