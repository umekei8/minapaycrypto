<?php

namespace App\Services\Billing;

use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantCashback;
use App\Models\MerchantInitialFee;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\ProductPrice;
use App\Models\TerminalOrder;
use App\Support\Tax;
use Illuminate\Support\Collection;

/**
 * 収益管理 (mockup a-revenue), all tax-inclusive. Only issued documents count (fee invoices, terminal and business
 * card orders, join fee invoices, online initial fee invoices, confirmed agent statements and cashbacks). The online
 * monthly fee is a line of the fee invoice; it is shown as its own row (its amount with its share of the tax).
 *
 * - accrual (請求ベース): a document belongs to the month it was billed for (fee invoices and statements by their
 *   period, terminal orders and join fee invoices by their issue date, business card orders by their order date).
 * - cash (入金ベース): a document belongs to the month it was settled (paid_on). An agent statement settles the
 *   monthly fee and the rewards together when it is paid (or, with nothing to pay, when it is issued). Terminal
 *   cost follows the order's payment, and a cashback counts with what was transferred, carry-over included.
 *
 * A month never changes once it is over: a document stays in its month even when it is canceled or voided later,
 * and the cancellation is a separate 取消 (reversal) in the month it happened — on the accrual basis the month of
 * canceled_at / voided_at, on the cash basis the month the paid money was refunded (refunded_on). Fee invoices are
 * voided only while unpaid and replaced by a reissue for the same period, so they keep their own rule (void = gone).
 */
class Revenue
{
    public const BASES = ['accrual' => '請求ベース（発生した月）', 'cash' => '入金ベース（入金された月）'];

    /** @return array{sales: array, costs: array, sales_total:int, canceled_total:int, collected:int, unpaid:int, costs_total:int, gross:int, confirmed: array, docs: array} */
    public function forMonth(string $period, string $basis = 'accrual'): array
    {
        $cash = $basis === 'cash';
        $docs = $cash ? $this->cashDocs($period) : $this->accrualDocs($period);
        ['fees' => $fees, 'orders' => $orders, 'cards' => $cards, 'agents' => $agents, 'cashbacks' => $cashbacks, 'joinFees' => $joinFees] = $docs;
        ['orders' => $xOrders, 'cards' => $xCards, 'joinFees' => $xJoinFees] = $docs['reversals'];
        $initialFees = $docs['initialFees'];
        $xInitialFees = $docs['reversals']['initialFees'];

        // The monthly fee is collected by offsetting the rewards; what the rewards did not cover is invoiced.
        $feeBilled = (int) $agents->sum('monthly_fee');
        $feeOpen = (int) $agents->where('kind', 'invoice')->where('status', 'unpaid')->sum(fn ($s) => $s->amount());
        // Accrual: collected = money received for the month's documents (a later refund is a 取消, not "uncollected").
        $paid = fn ($docs, string $field) => $cash ? (int) $docs->sum($field)
            : (int) $docs->filter(fn ($d) => $d->status === 'paid' || $d->paid_on !== null)->sum($field);
        $open = fn ($docs, string $field) => $cash ? 0 : (int) $docs->where('status', 'unpaid')->sum($field);
        $refund = fn ($docs) => (int) $docs->sum(fn ($d) => $cash ? $d->refund_amount_jpy : $d->total_jpy);

        // Fee invoices carry the online monthly fee: split out with its share of the tax, the rest is the payment fee.
        $monthlyIncl = fn ($i) => (int) $i->online_monthly_jpy + Tax::of((int) $i->online_monthly_jpy, (string) $i->tax_rate);
        foreach ($fees as $i) {
            $i->setAttribute('online_monthly_incl', $monthlyIncl($i));
            $i->setAttribute('usage_fee_incl', (int) $i->total_jpy - $monthlyIncl($i));
        }
        $withMonthly = $fees->filter(fn ($i) => $i->online_monthly_jpy > 0);
        $sales = [
            ['key' => 'fee', 'label' => 'プラットフォーム利用料', 'count' => $fees->filter(fn ($i) => $i->usage_fee_incl > 0)->count().'店', 'billed' => (int) $fees->sum('usage_fee_incl'), 'canceled' => 0,
                'collected' => $paid($fees, 'usage_fee_incl'), 'open' => $open($fees, 'usage_fee_incl')],
            ['key' => 'online_monthly', 'label' => 'オンライン月額費用', 'count' => $withMonthly->count().'店', 'billed' => (int) $withMonthly->sum('online_monthly_incl'), 'canceled' => 0,
                'collected' => $paid($withMonthly, 'online_monthly_incl'), 'open' => $open($withMonthly, 'online_monthly_incl')],
            ['key' => 'online_initial', 'label' => 'オンライン初期費用', 'count' => $initialFees->count().'件', 'billed' => (int) $initialFees->sum('amount_jpy'),
                'canceled' => (int) $xInitialFees->sum('amount_jpy'), 'collected' => $paid($initialFees, 'amount_jpy'), 'open' => $open($initialFees, 'amount_jpy')],
            ['key' => 'terminal', 'label' => '端末販売（代理店への卸）', 'count' => $orders->sum('quantity').'台', 'billed' => (int) $orders->sum('total_jpy'),
                'canceled' => $refund($xOrders), 'collected' => $paid($orders, 'total_jpy'), 'open' => $open($orders, 'total_jpy')],
            ['key' => 'card', 'label' => '名刺販売（代理店）', 'count' => $cards->sum('quantity').'個', 'billed' => (int) $cards->sum('total_jpy'),
                'canceled' => $refund($xCards), 'collected' => $paid($cards, 'total_jpy'), 'open' => $open($cards, 'total_jpy')],
            ['key' => 'join', 'label' => '代理店加盟金', 'count' => $joinFees->count().'件', 'billed' => (int) $joinFees->sum('amount_jpy'),
                'canceled' => (int) $xJoinFees->sum('amount_jpy'), 'collected' => $paid($joinFees, 'amount_jpy'), 'open' => $open($joinFees, 'amount_jpy')],
            ['key' => 'monthly', 'label' => '代理店月額費用', 'count' => $agents->where('monthly_fee', '>', 0)->count().'社', 'billed' => $feeBilled, 'canceled' => 0,
                'collected' => $feeBilled - $feeOpen, 'open' => $cash ? 0 : $feeOpen],
        ];
        $cbField = $cash ? 'total_jpy' : 'amount_jpy';
        $costs = [
            ['key' => 'terminal_reward', 'label' => '代理店：端末販売報酬', 'count' => $agents->where('terminal_amount', '>', 0)->count().'社', 'amount' => (int) $agents->sum('terminal_amount'), 'canceled' => 0],
            ['key' => 'continuing', 'label' => '代理店：継続報酬', 'count' => $agents->where('continuing_amount', '>', 0)->count().'社', 'amount' => (int) $agents->sum('continuing_amount'), 'canceled' => 0],
            ['key' => 'referral', 'label' => '代理店：紹介報酬', 'count' => $agents->where('referral_amount', '>', 0)->count().'社', 'amount' => (int) $agents->sum('referral_amount'), 'canceled' => 0],
            ['key' => 'cashback', 'label' => '加盟店：キャッシュバック', 'count' => $cashbacks->where($cbField, '>', 0)->count().'店', 'amount' => (int) $cashbacks->sum($cbField), 'canceled' => 0],
            ['key' => 'cogs', 'label' => '端末の仕入原価', 'count' => $orders->sum('quantity').'台', 'amount' => (int) $orders->sum(fn ($o) => $this->unitCost($o)),
                'canceled' => (int) $xOrders->sum(fn ($o) => $this->unitCost($o))],
        ];
        $billed = array_sum(array_column($sales, 'billed'));
        $canceled = array_sum(array_column($sales, 'canceled'));
        $salesTotal = $billed - $canceled;
        $costsTotal = array_sum(array_column($costs, 'amount')) - array_sum(array_column($costs, 'canceled'));

        return ['sales' => $sales, 'costs' => $costs, 'billed_total' => $billed, 'canceled_total' => $canceled, 'sales_total' => $salesTotal,
            'collected' => array_sum(array_column($sales, 'collected')), 'unpaid' => array_sum(array_column($sales, 'open')),
            'costs_total' => $costsTotal, 'gross' => $salesTotal - $costsTotal, 'docs' => $docs,
            'confirmed' => ['fee' => MonthClose::where('period', $period)->where('status', 'confirmed')->exists(),
                'agents' => AgentSettlement::where('period', $period)->exists(), 'cashback' => MerchantCashback::where('period', $period)->exists()]];
    }

    /** Merchants with the largest fee invoices of the month (accrual), with their completed payment volume. */
    public function topMerchants(string $period, int $limit = 10): Collection
    {
        [$from, $to] = MonthClose::range($period);
        $invoices = FeeInvoice::where('period', $period)->where('status', '!=', 'void')->orderByDesc('total_jpy')->limit($limit)->get();
        $volume = Payment::whereIn('merchant_id', $invoices->pluck('merchant_id'))->whereIn('status', ['confirmed', 'overpaid'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)->toBase()->selectRaw('merchant_id, sum(amount_jpy) as v')
            ->groupBy('merchant_id')->pluck('v', 'merchant_id');
        $merchants = Merchant::whereIn('id', $invoices->pluck('merchant_id'))->get(['id', 'code', 'store_name'])->keyBy('id');

        return $invoices->map(fn ($i) => ['merchant' => $merchants[$i->merchant_id] ?? null, 'volume' => (int) ($volume[$i->merchant_id] ?? 0),
            'fee' => (int) $i->total_jpy, 'invoice' => $i]);
    }

    /** Per agent: what we billed it (terminals, business cards, join fee, monthly fee, less 取消) and what we owe it (rewards), from the same documents. */
    public function byAgent(array $docs): Collection
    {
        $rows = [];
        $add = function (int $id, int $sales, int $costs) use (&$rows) {
            $rows[$id] ??= ['sales' => 0, 'costs' => 0];
            $rows[$id]['sales'] += $sales;
            $rows[$id]['costs'] += $costs;
        };
        foreach ($docs['orders'] as $o) {
            $add($o->agent_id, (int) $o->total_jpy, 0);
        }
        foreach ($docs['cards'] as $c) {
            $add($c->agent_id, (int) $c->total_jpy, 0);
        }
        foreach ($docs['joinFees'] as $j) {
            $add($j->agent_id, (int) $j->amount_jpy, 0);
        }
        foreach (['orders', 'cards'] as $k) {
            foreach ($docs['reversals'][$k] as $o) {
                $add($o->agent_id, -(int) ($docs['basis'] === 'cash' ? $o->refund_amount_jpy : $o->total_jpy), 0);
            }
        }
        foreach ($docs['reversals']['joinFees'] as $j) {
            $add($j->agent_id, -(int) $j->amount_jpy, 0);
        }
        foreach ($docs['agents'] as $s) {
            $add($s->agent_id, (int) $s->monthly_fee, $s->rewards());
        }
        $agents = Agent::whereIn('id', array_keys($rows))->get(['id', 'code', 'company'])->keyBy('id');

        return collect($rows)->map(fn ($r, $id) => $r + ['agent' => $agents[$id] ?? null])->sortByDesc(fn ($r) => $r['sales'] + $r['costs'])->values();
    }

    /** Tax-inclusive cost of the terminals of an order, from the master price on its issue date. */
    public function unitCost(TerminalOrder $o): int
    {
        return $o->quantity * (ProductPrice::for('unit_cost', $o->issued_on)?->amountInclTax() ?? 0);
    }

    private function accrualDocs(string $period): array
    {
        [$fromAt, $toAt] = MonthClose::range($period);
        [$from, $to] = [$fromAt->toDateString(), $toAt->toDateString()];
        $in = fn (string $col) => fn ($q) => $q->where($col, '>=', $fromAt)->where($col, '<', $toAt);
        // When a cancellation happened; rows from before the timestamp was kept fall back to their last update.
        $endedIn = fn (string $col) => fn ($q) => $q->where($in($col))->orWhere(fn ($q) => $q->whereNull($col)->where($in('updated_at')));

        return [
            'basis' => 'accrual',
            'fees' => FeeInvoice::where('period', $period)->where('status', '!=', 'void')->get(),
            'orders' => TerminalOrder::where('issued_on', '>=', $from)->where('issued_on', '<', $to)->get(),
            'cards' => BusinessCardOrder::where($in('created_at'))->get(),
            'agents' => AgentSettlement::where('period', $period)->get(),
            'cashbacks' => MerchantCashback::where('period', $period)->get(),
            'joinFees' => AgentJoinFee::where('issued_on', '>=', $from)->where('issued_on', '<', $to)->get(),
            'initialFees' => MerchantInitialFee::where('issued_on', '>=', $from)->where('issued_on', '<', $to)->get(),
            'reversals' => [
                'orders' => TerminalOrder::where('status', 'canceled')->where($endedIn('canceled_at'))->get(),
                'cards' => BusinessCardOrder::where('status', 'canceled')->where($endedIn('canceled_at'))->get(),
                'joinFees' => AgentJoinFee::where('status', 'void')->where($endedIn('voided_at'))->get(),
                'initialFees' => MerchantInitialFee::where('status', 'void')->where($endedIn('voided_at'))->get(),
            ],
        ];
    }

    private function cashDocs(string $period): array
    {
        [$from, $to] = array_map(fn ($d) => $d->toDateString(), MonthClose::range($period));
        $paidIn = fn ($q) => $q->where('paid_on', '>=', $from)->where('paid_on', '<', $to);
        $refundedIn = fn ($q) => $q->where('refund_status', 'refunded')->where('refunded_on', '>=', $from)->where('refunded_on', '<', $to);

        return [
            'basis' => 'cash',
            'fees' => FeeInvoice::where('status', 'paid')->where($paidIn)->get(),
            // Paid orders count in the month of payment whatever happened later; a refund is a 取消 in its own month.
            'orders' => TerminalOrder::whereNotNull('paid_on')->where($paidIn)->get(),
            'cards' => BusinessCardOrder::whereNotNull('paid_on')->where($paidIn)->get(),
            'agents' => AgentSettlement::where(fn ($q) => $q->where('status', 'paid')->where($paidIn))
                ->orWhere(fn ($q) => $q->where('status', 'none')->where('issued_on', '>=', $from)->where('issued_on', '<', $to))->get(),
            'cashbacks' => MerchantCashback::where('status', 'paid')->where($paidIn)->get(),
            'joinFees' => AgentJoinFee::whereNotNull('paid_on')->where($paidIn)->get(),
            'initialFees' => MerchantInitialFee::whereNotNull('paid_on')->where($paidIn)->get(),
            'reversals' => [
                'orders' => TerminalOrder::where($refundedIn)->get(),
                'cards' => BusinessCardOrder::where($refundedIn)->get(),
                'joinFees' => collect(),   // join fees are voided only while unpaid
                'initialFees' => collect(),   // so are online initial fees
            ],
        ];
    }
}
