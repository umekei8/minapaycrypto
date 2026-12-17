<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Services\Agents\Rewards;
use App\Support\Csv;
use App\Support\PaymentView;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 取引・継続報酬 (mockup g-tx): the referred merchants' payments of a month and the continuing reward.
 * Only what the reward is based on is shown: no payment IDs, addresses, customers or transactions.
 */
class PaymentController extends Controller
{
    /** Payments that count for the month: completed in it, or detected (still waiting) in it. */
    private static function monthQuery(array $ids, $from, $to)
    {
        return Payment::with('merchant:id,code,store_name')->whereIn('merchant_id', $ids)
            ->where(fn ($q) => $q->where(fn ($c) => $c->whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to))
                ->orWhere(fn ($d) => $d->where('status', 'detected')->where('created_at', '>=', $from)->where('created_at', '<', $to)));
    }

    /** 明細CSV of the month (mockup g-reward): the same rows as the list. */
    public function csv(Request $request): StreamedResponse
    {
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];
        $agent = $request->user('agent')->agent;
        [$from, $to] = MonthClose::range($period);
        $q = self::monthQuery($agent->merchants()->pluck('id')->all() ?: [0], $from, $to)->orderBy('id');

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            Csv::put($out, ['決済日時', '完了日時', '加盟店コード', '店舗名', 'チャネル', '通貨', '受取数量', '決済額（円）', '状態']);
            $q->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $p) {
                    Csv::put($out, [$p->created_at->format('Y-m-d H:i:s'), $p->confirmed_at?->format('Y-m-d H:i:s'), $p->merchant?->code, $p->merchant?->store_name,
                        PaymentView::CHANNEL[$p->channel] ?? $p->channel, $p->currency, PaymentView::amount($p->received_amount, $p->currency), $p->total_jpy,
                        PaymentView::STATUS[$p->status][0] ?? $p->status]);
                }
            });
            fclose($out);
        }, "payments-{$period}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function index(Request $request, Rewards $rewards): View
    {
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];
        $agent = $request->user('agent')->agent->load('rank');
        $r = $rewards->forMonth($agent, $period);
        [$from, $to] = MonthClose::range($period);
        $ids = $agent->merchants()->pluck('id')->all() ?: [0];
        $payments = self::monthQuery($ids, $from, $to)->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate(100, ['id', 'merchant_id', 'channel', 'currency', 'received_amount', 'rate_jpy', 'total_jpy', 'status', 'created_at', 'confirmed_at'])->withQueryString();
        $waiting = Payment::whereIn('merchant_id', $ids)->where('status', 'detected')->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('total_jpy');

        return view('agent.payments', ['periods' => $periods, 'period' => $period, 'r' => $r, 'payments' => $payments, 'waiting' => (int) $waiting,
            'rate' => (string) ($agent->rank->termsOn($from->isFuture() ? now() : $from)?->continuing_rate ?? '0')]);
    }
}
