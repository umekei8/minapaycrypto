<?php

namespace App\Services\Billing;

use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\FeeInvoice;
use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Models\ProductPrice;
use App\Models\TerminalOrder;

/**
 * 収益管理 (mockup a-revenue), on an accrual basis: only issued documents count (fee invoices, terminal order
 * invoices, confirmed agent statements and cashbacks), all tax-inclusive. A month whose documents are not issued
 * yet shows what exists so far.
 */
class Revenue
{
    private const PAID_ORDERS = ['paid', 'preparing', 'shipped', 'delivered'];

    /** @return array{sales: array, costs: array, sales_total:int, collected:int, unpaid:int, costs_total:int, gross:int} */
    public function forMonth(string $period): array
    {
        [$from, $to] = MonthClose::range($period);

        $fees = FeeInvoice::where('period', $period)->where('status', '!=', 'void')->get(['total_jpy', 'status']);
        $orders = TerminalOrder::where('issued_on', '>=', $from->toDateString())->where('issued_on', '<', $to->toDateString())
            ->where('status', '!=', 'canceled')->get(['quantity', 'total_jpy', 'status', 'issued_on']);
        $agents = AgentSettlement::where('period', $period)->get();
        $cashbacks = MerchantCashback::where('period', $period)->get(['amount_jpy']);
        $joinFees = AgentJoinFee::where('issued_on', '>=', $from->toDateString())->where('issued_on', '<', $to->toDateString())->where('status', '!=', 'void')->get(['amount_jpy', 'status']);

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
        $cogs = (int) $orders->sum(fn ($o) => $o->quantity * (ProductPrice::for('unit_cost', $o->issued_on)?->amountInclTax() ?? 0));
        $costs = [
            ['key' => 'terminal_reward', 'label' => '代理店：端末販売報酬', 'amount' => (int) $agents->sum('terminal_amount')],
            ['key' => 'continuing', 'label' => '代理店：継続報酬', 'amount' => (int) $agents->sum('continuing_amount')],
            ['key' => 'referral', 'label' => '代理店：紹介報酬', 'amount' => (int) $agents->sum('referral_amount')],
            ['key' => 'cashback', 'label' => '加盟店：キャッシュバック', 'amount' => (int) $cashbacks->sum('amount_jpy')],
            ['key' => 'cogs', 'label' => '端末の仕入原価（'.$orders->sum('quantity').'台）', 'amount' => $cogs],
        ];
        $salesTotal = array_sum(array_column($sales, 'billed'));
        $collected = array_sum(array_column($sales, 'collected'));
        $costsTotal = array_sum(array_column($costs, 'amount'));

        return ['sales' => $sales, 'costs' => $costs, 'sales_total' => $salesTotal, 'collected' => $collected, 'unpaid' => $salesTotal - $collected,
            'costs_total' => $costsTotal, 'gross' => $salesTotal - $costsTotal,
            'confirmed' => ['fee' => MonthClose::where('period', $period)->where('status', 'confirmed')->exists(), 'agents' => $agents->isNotEmpty(), 'cashback' => $cashbacks->isNotEmpty()]];
    }
}
