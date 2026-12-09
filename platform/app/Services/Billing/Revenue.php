<?php

namespace App\Services\Billing;

use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\ProductPrice;
use App\Models\TerminalOrder;
use Illuminate\Support\Collection;

/**
 * 収益管理 (mockup a-revenue), all tax-inclusive. Only issued documents count (fee invoices, terminal order
 * invoices, join fee invoices, confirmed agent statements and cashbacks).
 *
 * - accrual (請求ベース): a document belongs to the month it was billed for (fee invoices and statements by their
 *   period, order and join fee invoices by their issue date).
 * - cash (入金ベース): a document belongs to the month it was settled (paid_on). An agent statement settles the
 *   monthly fee and the rewards together when it is paid (or, with nothing to pay, when it is issued). Terminal
 *   cost follows the order's payment, and a cashback counts with what was transferred, carry-over included.
 */
class Revenue
{
    public const BASES = ['accrual' => '請求ベース（発生した月）', 'cash' => '入金ベース（入金された月）'];

    private const PAID_ORDERS = ['paid', 'preparing', 'shipped', 'delivered'];

    /** @return array{sales: array, costs: array, sales_total:int, collected:int, unpaid:int, costs_total:int, gross:int, confirmed: array, docs: array} */
    public function forMonth(string $period, string $basis = 'accrual'): array
    {
        $docs = $basis === 'cash' ? $this->cashDocs($period) : $this->accrualDocs($period);
        ['fees' => $fees, 'orders' => $orders, 'agents' => $agents, 'cashbacks' => $cashbacks, 'joinFees' => $joinFees] = $docs;

        // The monthly fee is collected by offsetting the rewards; what the rewards did not cover is invoiced.
        $feeBilled = (int) $agents->sum('monthly_fee');
        $feeOpen = (int) $agents->where('kind', 'invoice')->where('status', 'unpaid')->sum(fn ($s) => $s->amount());

        $sales = [
            ['key' => 'fee', 'label' => 'プラットフォーム利用料', 'count' => $fees->count().'店', 'billed' => (int) $fees->sum('total_jpy'),
                'collected' => (int) $fees->where('status', 'paid')->sum('total_jpy')],
            ['key' => 'terminal', 'label' => '端末販売（代理店への卸）', 'count' => $orders->sum('quantity').'台', 'billed' => (int) $orders->sum('total_jpy'),
                'collected' => (int) $orders->whereIn('status', self::PAID_ORDERS)->sum('total_jpy')],
            ['key' => 'join', 'label' => '代理店加盟金', 'count' => $joinFees->count().'件', 'billed' => (int) $joinFees->sum('amount_jpy'),
                'collected' => (int) $joinFees->where('status', 'paid')->sum('amount_jpy')],
            ['key' => 'monthly', 'label' => '代理店月額費用', 'count' => $agents->where('monthly_fee', '>', 0)->count().'社', 'billed' => $feeBilled,
                'collected' => $feeBilled - $feeOpen],
        ];
        $cbField = $basis === 'cash' ? 'total_jpy' : 'amount_jpy';
        $costs = [
            ['key' => 'terminal_reward', 'label' => '代理店：端末販売報酬', 'count' => $agents->where('terminal_amount', '>', 0)->count().'社', 'amount' => (int) $agents->sum('terminal_amount')],
            ['key' => 'continuing', 'label' => '代理店：継続報酬', 'count' => $agents->where('continuing_amount', '>', 0)->count().'社', 'amount' => (int) $agents->sum('continuing_amount')],
            ['key' => 'referral', 'label' => '代理店：紹介報酬', 'count' => $agents->where('referral_amount', '>', 0)->count().'社', 'amount' => (int) $agents->sum('referral_amount')],
            ['key' => 'cashback', 'label' => '加盟店：キャッシュバック', 'count' => $cashbacks->where($cbField, '>', 0)->count().'店', 'amount' => (int) $cashbacks->sum($cbField)],
            ['key' => 'cogs', 'label' => '端末の仕入原価', 'count' => $orders->sum('quantity').'台', 'amount' => (int) $orders->sum(fn ($o) => $this->unitCost($o))],
        ];
        $salesTotal = array_sum(array_column($sales, 'billed'));
        $collected = array_sum(array_column($sales, 'collected'));
        $costsTotal = array_sum(array_column($costs, 'amount'));

        return ['sales' => $sales, 'costs' => $costs, 'sales_total' => $salesTotal, 'collected' => $collected, 'unpaid' => $salesTotal - $collected,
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

    /** Per agent: what we billed it (terminals, join fee, monthly fee) and what we owe it (rewards), from the same documents. */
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
        foreach ($docs['joinFees'] as $j) {
            $add($j->agent_id, (int) $j->amount_jpy, 0);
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
        [$from, $to] = array_map(fn ($d) => $d->toDateString(), MonthClose::range($period));

        return [
            'fees' => FeeInvoice::where('period', $period)->where('status', '!=', 'void')->get(),
            'orders' => TerminalOrder::where('issued_on', '>=', $from)->where('issued_on', '<', $to)->where('status', '!=', 'canceled')->get(),
            'agents' => AgentSettlement::where('period', $period)->get(),
            'cashbacks' => MerchantCashback::where('period', $period)->get(),
            'joinFees' => AgentJoinFee::where('issued_on', '>=', $from)->where('issued_on', '<', $to)->where('status', '!=', 'void')->get(),
        ];
    }

    private function cashDocs(string $period): array
    {
        [$from, $to] = array_map(fn ($d) => $d->toDateString(), MonthClose::range($period));
        $paidIn = fn ($q) => $q->where('paid_on', '>=', $from)->where('paid_on', '<', $to);

        return [
            'fees' => FeeInvoice::where('status', 'paid')->where($paidIn)->get(),
            'orders' => TerminalOrder::whereIn('status', self::PAID_ORDERS)->where($paidIn)->get(),
            'agents' => AgentSettlement::where(fn ($q) => $q->where('status', 'paid')->where($paidIn))
                ->orWhere(fn ($q) => $q->where('status', 'none')->where('issued_on', '>=', $from)->where('issued_on', '<', $to))->get(),
            'cashbacks' => MerchantCashback::where('status', 'paid')->where($paidIn)->get(),
            'joinFees' => AgentJoinFee::where('status', 'paid')->where($paidIn)->get(),
        ];
    }
}
