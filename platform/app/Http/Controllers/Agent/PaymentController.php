<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Services\Agents\Rewards;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 取引・継続報酬 (mockup g-tx): the referred merchants' payments of a month and the continuing reward.
 * Only what the reward is based on is shown: no payment IDs, addresses, customers or transactions.
 */
class PaymentController extends Controller
{
    public function index(Request $request, Rewards $rewards): View
    {
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];
        $agent = $request->user('agent')->agent->load('rank');
        $r = $rewards->forMonth($agent, $period);
        [$from, $to] = MonthClose::range($period);
        $ids = $agent->merchants()->pluck('id')->all() ?: [0];
        $payments = Payment::with('merchant:id,code,store_name')->whereIn('merchant_id', $ids)
            ->where(fn ($q) => $q->where(fn ($c) => $c->whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to))
                ->orWhere(fn ($d) => $d->where('status', 'detected')->where('created_at', '>=', $from)->where('created_at', '<', $to)))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate(100, ['id', 'merchant_id', 'channel', 'currency', 'received_amount', 'rate_jpy', 'total_jpy', 'status', 'created_at', 'confirmed_at'])->withQueryString();
        $waiting = Payment::whereIn('merchant_id', $ids)->where('status', 'detected')->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('total_jpy');

        return view('agent.payments', ['periods' => $periods, 'period' => $period, 'r' => $r, 'payments' => $payments, 'waiting' => (int) $waiting,
            'rate' => (string) ($agent->rank->termsOn($from->isFuture() ? now() : $from)?->continuing_rate ?? '0')]);
    }
}
