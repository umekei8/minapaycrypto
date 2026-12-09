<?php

namespace App\Services\Billing;

use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\FeeInvoice;
use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Models\TerminalOrder;

/**
 * 仕訳CSV: double-entry rows for one month, tax-inclusive (税込経理), for import into accounting software.
 * The software is not chosen yet, so this is a generic layout; account names live in ACCOUNTS only, to be
 * matched to the chart of accounts once it is decided.
 *
 * A month holds the billings it accrues (as on the accrual revenue screen) and the money that moved in it
 * (paid_on in the month), so that each receivable and payable is booked once and cleared once.
 */
class Journal
{
    public const ACCOUNTS = [
        'receivable' => '売掛金', 'payable' => '未払金', 'bank' => '普通預金', 'sales' => '売上高', 'cogs' => '売上原価', 'stock' => '商品',
        'reward' => '支払手数料', 'cashback' => '販売促進費',
    ];

    public const HEADER = ['日付', '伝票番号', '借方勘定科目', '借方補助科目', '借方金額', '貸方勘定科目', '貸方補助科目', '貸方金額', '取引先', '摘要'];

    public function __construct(private Revenue $revenue) {}

    /** @return list<array> rows in HEADER order, by date */
    public function forMonth(string $period): array
    {
        [$from, $to] = array_map(fn ($d) => $d->toDateString(), MonthClose::range($period));
        $end = MonthClose::range($period)[1]->subDay()->toDateString();
        $label = MonthClose::label($period);
        $rows = [];
        $add = function (string $date, string $no, string $dr, string $drSub, string $cr, string $crSub, int $amount, string $partner, string $memo) use (&$rows) {
            if ($amount > 0) {
                $a = self::ACCOUNTS;
                $rows[] = [$date, $no, $a[$dr], $drSub, $amount, $a[$cr], $crSub, $amount, $partner, $memo];
            }
        };
        $m = fn ($x) => trim(($x->merchant?->code ?? '').' '.($x->merchant?->store_name ?? ''));
        $g = fn ($x) => trim(($x->agent?->code ?? '').' '.($x->agent?->company ?? ''));

        // Billings of the month
        $docs = $this->revenue->forMonth($period)['docs'];
        foreach ($docs['fees']->load('merchant') as $i) {
            $add($end, $i->number, 'receivable', '', 'sales', 'プラットフォーム利用料', (int) $i->total_jpy, $m($i), "{$label}分 利用料");
        }
        foreach ($docs['orders']->load('agent') as $o) {
            $add($o->issued_on->toDateString(), $o->number, 'receivable', '', 'sales', '端末販売', (int) $o->total_jpy, $g($o), "端末 {$o->quantity}台");
            $add($o->issued_on->toDateString(), $o->number, 'cogs', '', 'stock', '端末', $this->revenue->unitCost($o), $g($o), "端末 {$o->quantity}台 仕入原価");
        }
        foreach ($docs['joinFees']->load('agent') as $j) {
            $add($j->issued_on->toDateString(), $j->number, 'receivable', '', 'sales', '代理店加盟金', (int) $j->amount_jpy, $g($j), '加盟金');
        }
        foreach ($docs['agents']->load('agent') as $s) {
            $add($end, $s->number, 'receivable', '', 'sales', '代理店月額費用', (int) $s->monthly_fee, $g($s), "{$label}分 月額費用");
            $add($end, $s->number, 'reward', '代理店報酬', 'payable', '', $s->rewards(), $g($s), "{$label}分 報酬");
            $add($end, $s->number, 'payable', '', 'receivable', '', min($s->rewards(), (int) $s->monthly_fee), $g($s), '月額費用と報酬の相殺');
        }
        foreach ($docs['cashbacks']->load('merchant') as $c) {
            $add($end, $c->number, 'cashback', 'キャッシュバック', 'payable', '', (int) $c->amount_jpy, $m($c), "{$label}分 キャッシュバック");
        }

        // Money that moved in the month
        $paid = fn ($q) => $q->where('paid_on', '>=', $from)->where('paid_on', '<', $to);
        foreach (FeeInvoice::with('merchant')->where('status', 'paid')->where($paid)->get() as $i) {
            $add($i->paid_on->toDateString(), $i->number, 'bank', '', 'receivable', '', (int) $i->total_jpy, $m($i), '利用料 入金');
        }
        foreach (TerminalOrder::with('agent')->whereNotNull('paid_on')->where('status', '!=', 'canceled')->where($paid)->get() as $o) {
            $add($o->paid_on->toDateString(), $o->number, 'bank', '', 'receivable', '', (int) $o->total_jpy, $g($o), '端末代金 入金');
        }
        foreach (AgentJoinFee::with('agent')->where('status', 'paid')->where($paid)->get() as $j) {
            $add($j->paid_on->toDateString(), $j->number, 'bank', '', 'receivable', '', (int) $j->amount_jpy, $g($j), '加盟金 入金');
        }
        foreach (AgentSettlement::with('agent')->where('status', 'paid')->where($paid)->get() as $s) {
            $s->kind === 'payout'
                ? $add($s->paid_on->toDateString(), $s->number, 'payable', '', 'bank', '', $s->amount(), $g($s), '代理店報酬 振込')
                : $add($s->paid_on->toDateString(), $s->number, 'bank', '', 'receivable', '', $s->amount(), $g($s), '月額費用 入金');
        }
        foreach (MerchantCashback::with('merchant')->where('status', 'paid')->where($paid)->get() as $c) {
            $add($c->paid_on->toDateString(), $c->number, 'payable', '', 'bank', '', (int) $c->total_jpy, $m($c), 'キャッシュバック 振込');
        }

        usort($rows, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $rows;
    }
}
