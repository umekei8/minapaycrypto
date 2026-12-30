<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentRankHistory;
use App\Models\AgentRankTerm;
use App\Models\AgentSettlement;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantInitialFee;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Agent rewards of a month (tax-inclusive, as the rank terms are), computed from the formulas in the spec (報酬・キャッシュバックの計算):
 *  - terminal sales: terminals shipped to merchants (shipment registered) in the month × the reward per unit;
 *  - continuing: referred merchants' completed payments of the month (refunded ones included), each converted
 *    to yen at its own payment rate (received qty × applied rate, yen truncated), × the rate, truncated per merchant;
 *  - referral: join fees of referred agents, and online-only plan fees (initial and monthly) of referred merchants,
 *    paid in the month, at the reward fixed on payment (JoinFees::markPaid, OnlineFeeReferrals);
 *  - the month's monthly fee (tax-inclusive) is deducted (see monthlyFee()).
 * Each event uses the rank the agent had on its date (rank history) and that rank's terms in force on that date.
 *
 * Confirmed months (Settlements) are frozen: a shipment or a referral join fee included in a settlement is stamped
 * with it. A shipment or join fee dated into a month that was already confirmed (a back-dated ship date, a bank
 * statement imported late) is not lost: it is carried into the first month not confirmed yet, shown with its own
 * date as 「前月以前の分（確定後に登録）」. A month counts as confirmed once any agent was settled for it (months are
 * confirmed for all agents at once), so every month up to the latest confirmed one is closed.
 * Continuing rewards need no carrying: confirmed_at is always the time the chain watcher completed the payment,
 * so a payment can never fall into a month that has already ended.
 */
class Rewards
{
    public const CARRIED_NOTE = '前月以前の分（確定後に登録）';

    /** The latest confirmed month ("2026-12"), or null before the first confirmation. */
    public static function lastConfirmed(): ?string
    {
        return AgentSettlement::max('period');
    }

    public static function isClosed(string $period): bool
    {
        $last = self::lastConfirmed();

        return $last !== null && $period <= $last;
    }

    /**
     * The live figures of a month. For a month still open, they include what is carried in from confirmed months;
     * for a confirmed month, the rows of that month that its settlement paid plus those registered after it
     * (flagged "later": they are paid with the next open month).
     */
    public function forMonth(Agent $agent, string $period): array
    {
        [$from, $to] = MonthClose::range($period);
        $last = self::lastConfirmed();
        $closed = $last !== null && $period <= $last;
        // Only the first open month takes the rows of confirmed months.
        $takesCarried = $last !== null && ! $closed && $period === Carbon::createFromFormat('Y-m-d', $last.'-01')->addMonthNoOverflow()->format('Y-m');
        $own = $closed ? AgentSettlement::where('agent_id', $agent->id)->where('period', $period)->value('id') : null;

        $history = AgentRankHistory::of($agent);
        $termsCache = [];
        $termsOn = function (string $date) use ($agent, $history, &$termsCache) {
            $rank = AgentRankHistory::rankAt($agent, $date, $history);

            return [$rank, $termsCache[$rank?->id.'|'.$date] ??= $rank?->termsOn($date)];
        };
        // Stamped rows belong to their settlement; a closed month also lists its unstamped rows (paid later).
        $scope = function ($q, string $col) use ($closed, $own, $takesCarried, $from, $to) {
            $q->where($col, '<', $to->toDateString());
            if ($closed) {
                $q->where($col, '>=', $from->toDateString())->where(fn ($w) => $w->whereNull('agent_settlement_id')->when($own, fn ($o) => $o->orWhere('agent_settlement_id', $own)));
            } else {
                $q->whereNull('agent_settlement_id')->when(! $takesCarried, fn ($w) => $w->where($col, '>=', $from->toDateString()));
            }
        };

        $shipments = TerminalShipment::with('merchant')->where('agent_id', $agent->id)->where('status', 'shipped')
            ->where(fn ($q) => $scope($q, 'shipped_on'))->orderBy('shipped_on')->orderBy('id')->get();
        $terminalRows = $shipments->map(function (TerminalShipment $s) use ($termsOn, $from, $closed) {
            [$rank, $terms] = $termsOn($s->shipped_on->toDateString());
            $unit = (int) ($terms?->terminal_reward ?? 0);

            return ['shipment' => $s, 'id' => $s->id, 'number' => $s->number, 'date' => $s->shipped_on, 'merchant_id' => $s->merchant_id,
                'merchant_code' => $s->merchant?->code, 'merchant_name' => $s->merchant?->store_name, 'rank' => $rank?->code,
                'units' => $s->quantity, 'unit' => $unit, 'amount' => $unit * $s->quantity,
                'carried' => $s->shipped_on->lt($from), 'later' => $closed && $s->agent_settlement_id === null];
        });

        $merchants = $agent->merchants()->get(['id', 'code', 'store_name'])->keyBy('id');
        $payments = Payment::whereIn('merchant_id', $merchants->keys()->all() ?: [0])->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)->get(['merchant_id', 'received_amount', 'rate_jpy', 'confirmed_at']);
        $groups = [];
        foreach ($payments as $p) {
            $rank = AgentRankHistory::rankAt($agent, $p->confirmed_at, $history);
            $date = $p->confirmed_at->toDateString();
            $rate = (string) (($termsCache[$rank?->id.'|'.$date] ??= $rank?->termsOn($date))?->continuing_rate ?? '0');
            $m = $merchants[$p->merchant_id];
            $key = $p->merchant_id.'|'.$rate;
            $groups[$key] ??= ['merchant' => $m, 'merchant_id' => $m->id, 'merchant_code' => $m->code, 'merchant_name' => $m->store_name,
                'rate' => $rate, 'count' => 0, 'yen' => 0];
            $groups[$key]['count']++;
            $groups[$key]['yen'] += self::yen((string) $p->received_amount, (string) $p->rate_jpy);
        }
        $continuingRows = collect($groups)->map(fn ($g) => $g + [
            'amount' => (int) (string) BigDecimal::of($g['yen'])->multipliedBy($g['rate'])->toScale(0, RoundingMode::Down),
        ])->sortBy(fn ($g) => $g['merchant_code'])->values();

        $referralRows = AgentJoinFee::with('agent:id,code,company')->where('referrer_agent_id', $agent->id)->where('status', 'paid')
            ->where(fn ($q) => $scope($q, 'paid_on'))->orderBy('paid_on')->orderBy('id')->get()
            ->map(fn (AgentJoinFee $f) => ['fee' => $f, 'id' => $f->id, 'number' => $f->number, 'date' => $f->paid_on,
                'agent_code' => $f->agent->code, 'agent_name' => $f->agent->company, 'base' => (int) $f->amount_jpy, 'rate' => (string) $f->referral_rate,
                'amount' => (int) $f->referral_amount, 'carried' => $f->paid_on->lt($from), 'later' => $closed && $f->agent_settlement_id === null,
                'kind' => 'join']);
        // Online-only plan fees of referred merchants (initial fee, monthly fee), fixed on payment (OnlineFeeReferrals).
        foreach ([['online_initial', MerchantInitialFee::class], ['online_monthly', FeeInvoice::class]] as [$kind, $model]) {
            $model::with('merchant:id,code,store_name')->where('referral_agent_id', $agent->id)->where('status', 'paid')
                ->where(fn ($q) => $scope($q, 'paid_on'))->orderBy('paid_on')->orderBy('id')->get()
                ->each(function ($d) use (&$referralRows, $kind, $from, $closed) {
                    $referralRows->push(['fee' => $d, 'id' => $d->id, 'number' => $d->number, 'date' => $d->paid_on,
                        'agent_code' => $d->merchant?->code, 'agent_name' => $d->merchant?->store_name, 'base' => (int) $d->referral_base,
                        'rate' => (string) $d->referral_rate, 'amount' => (int) $d->referral_amount, 'carried' => $d->paid_on->lt($from),
                        'later' => $closed && $d->agent_settlement_id === null, 'kind' => $kind]);
                });
        }
        $referralRows = $referralRows->sortBy(fn ($r) => $r['date']->format('Y-m-d').'|'.$r['kind'].'|'.$r['number'])->values();

        [$rank, $monthTerms, $monthlyFee] = $this->monthlyFee($agent, $from, $to, $history);
        $terminal = (int) $terminalRows->sum('amount');
        $continuing = (int) $continuingRows->sum('amount');
        $referral = (int) $referralRows->sum('amount');
        $total = $terminal + $continuing + $referral;
        $later = (int) $terminalRows->where('later', true)->sum('amount') + (int) $referralRows->where('later', true)->sum('amount');

        return [
            'period' => $period, 'rank' => $rank, 'terms' => $monthTerms, 'closed' => $closed, 'settlement' => null,
            'terminal' => ['rows' => $terminalRows, 'units' => (int) $terminalRows->sum('units'), 'amount' => $terminal],
            'continuing' => ['rows' => $continuingRows, 'count' => (int) $continuingRows->sum('count'), 'yen' => (int) $continuingRows->sum('yen'), 'amount' => $continuing],
            'referral' => ['rows' => $referralRows, 'amount' => $referral],
            'monthly_fee' => $monthlyFee, 'total' => $total, 'net' => $total - $monthlyFee,
            'carried' => (int) $terminalRows->where('carried', true)->sum('amount') + (int) $referralRows->where('carried', true)->sum('amount'),
            'later' => $later,
            'billing' => $this->billing($agent, $from, $to),
        ];
    }

    /**
     * What to show for a month: the settlement's stored figures once it is confirmed (with "later": rows of the month
     * registered after the confirmation, paid with the next open month), else the live figures.
     * $settlement: the agent's settlement of the month when already loaded, false when known to have none.
     */
    public function statement(Agent $agent, string $period, AgentSettlement|false|null $settlement = null): array
    {
        $live = $this->forMonth($agent, $period);
        // null: look it up; false: known to have none
        $settlement ??= AgentSettlement::where('agent_id', $agent->id)->where('period', $period)->first() ?? false;

        return $settlement ? self::fromSettlement($settlement, $live) : $live;
    }

    /** The figures stored in a settlement, in the shape of forMonth() (live billing and "later" kept from $live). */
    public static function fromSettlement(AgentSettlement $s, array $live): array
    {
        $d = (array) $s->details;
        $split = fn (string $text) => array_pad(explode(' ', $text, 2), 2, '');
        $codes = collect($d['terminal'] ?? [])->concat($d['continuing'] ?? [])->filter(fn ($row) => ! isset($row['merchant_id']))
            ->map(fn ($row) => $split((string) $row['merchant'])[0])->unique()->values();
        $ids = $codes->isEmpty() ? collect() : Merchant::whereIn('code', $codes->all())->pluck('id', 'code');
        $merchant = function (array $row) use ($split, $ids) {
            [$code, $name] = $split((string) ($row['merchant'] ?? ''));

            return ['merchant_id' => $row['merchant_id'] ?? ($ids[$code] ?? null), 'merchant_code' => $row['merchant_code'] ?? $code,
                'merchant_name' => $row['merchant_name'] ?? $name];
        };
        $terminal = collect($d['terminal'] ?? [])->map(fn ($t) => $merchant($t) + ['number' => $t['shipment'], 'date' => Carbon::parse($t['shipped_on']),
            'rank' => $t['rank'] ?? null, 'units' => (int) $t['units'], 'unit' => (int) $t['unit'], 'amount' => (int) $t['amount'],
            'carried' => (bool) ($t['carried'] ?? false), 'later' => false]);
        $continuing = collect($d['continuing'] ?? [])->map(fn ($c) => $merchant($c) + ['count' => (int) $c['count'], 'yen' => (int) $c['yen'],
            'rate' => (string) $c['rate'], 'amount' => (int) $c['amount']]);
        $referral = collect($d['referral'] ?? [])->map(function ($f) use ($split) {
            [$code, $name] = $split((string) $f['agent']);

            return ['number' => $f['join_fee'], 'date' => Carbon::parse($f['paid_on']), 'agent_code' => $code, 'agent_name' => $name,
                'base' => (int) $f['base'], 'rate' => (string) $f['rate'], 'amount' => (int) $f['amount'], 'carried' => (bool) ($f['carried'] ?? false), 'later' => false,
                'kind' => $f['kind'] ?? 'join'];
        });
        $rank = new AgentRank(['code' => $s->rank['code'] ?? '', 'name' => $s->rank['name'] ?? '']);

        return [
            'period' => $s->period, 'rank' => $rank, 'terms' => null, 'closed' => true, 'settlement' => $s,
            'terminal' => ['rows' => $terminal, 'units' => (int) $terminal->sum('units'), 'amount' => (int) $s->terminal_amount],
            'continuing' => ['rows' => $continuing, 'count' => (int) $continuing->sum('count'), 'yen' => (int) $continuing->sum('yen'), 'amount' => (int) $s->continuing_amount],
            'referral' => ['rows' => $referral, 'amount' => (int) $s->referral_amount],
            'monthly_fee' => (int) $s->monthly_fee, 'total' => $s->rewards(), 'net' => (int) $s->net,
            'carried' => (int) $terminal->where('carried', true)->sum('amount') + (int) $referral->where('carried', true)->sum('amount'),
            'later' => (int) ($live['later'] ?? 0),
            'billing' => $live['billing'],
        ];
    }

    /**
     * The monthly fee of a month (owner's policy, 2026-12; change it here):
     *  - charged only for months that end after the agent was activated (an agent waiting for its join fee pays nothing);
     *  - charged in full from the month of activation, a partial first month included (no proration);
     *  - suspended agents are still charged (status is not looked at, so the outcome never depends on when the
     *    month is confirmed);
     *  - at the rank in force on the first day of the month (on the activation date for the first month), with
     *    that rank's terms in force on the same date.
     *
     * @return array{0: ?AgentRank, 1: ?AgentRankTerm, 2: int}
     */
    public function monthlyFee(Agent $agent, Carbon $from, Carbon $to, ?Collection $history = null): array
    {
        $on = $agent->activated_at && $agent->activated_at->gt($from) ? $agent->activated_at->toDateString() : $from->toDateString();
        $rank = AgentRankHistory::rankAt($agent, $on, $history);
        $terms = $rank?->termsOn($on);

        return [$rank, $terms, $agent->activeBefore($to) ? (int) ($terms?->monthly_fee ?? 0) : 0];
    }

    /**
     * What the operator billed the agent in the month (terminal orders, business cards, join fees), paid by bank
     * transfer and not offset against the rewards. A cancellation does not erase the charge: it adds a minus line
     * on the day it was canceled, so a charge canceled the same day nets to zero on that day.
     *
     * @return array{rows: list<array{date: Carbon, kind: string, number: string, label: string, amount: int, earlier: bool}>, billed: int, canceled: int, net: int, only_earlier_cancellations: bool}
     */
    public function billing(Agent $agent, Carbon $from, Carbon $to): array
    {
        $in = fn ($d) => $d && $d->gte($from) && $d->lt($to);
        $rows = [];
        $add = function ($billedOn, $canceledOn, string $kind, string $number, string $label, int $amount, string $reason = '') use (&$rows, $in, $from) {
            if ($in($billedOn)) {
                $rows[] = ['date' => $billedOn, 'kind' => $kind, 'number' => $number, 'label' => $label, 'amount' => $amount, 'earlier' => false];
            }
            if ($in($canceledOn)) {
                // The charge of an earlier month is not listed here: the cancellation says which bill it takes back.
                $earlier = $billedOn && $billedOn->lt($from);
                $rows[] = ['date' => $canceledOn, 'kind' => $kind, 'number' => $number, 'earlier' => $earlier, 'amount' => -$amount,
                    'label' => '取消：'.$label.($earlier ? '（'.$billedOn->format('Y-m-d').' ご請求分）' : '').($reason !== '' ? '（'.$reason.'）' : '')];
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

        // Only cancellations of charges billed in earlier months: the minus total is not a new charge or a credit by itself.
        $onlyEarlier = $rows !== [] && ! in_array(false, array_column($rows, 'earlier'), true);

        return ['rows' => $rows, 'billed' => $billed, 'canceled' => $canceled, 'net' => $billed + $canceled, 'only_earlier_cancellations' => $onlyEarlier];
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
