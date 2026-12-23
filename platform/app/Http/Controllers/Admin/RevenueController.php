<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MonthClose;
use App\Services\Agents\Rewards;
use App\Services\Billing\Journal;
use App\Services\Billing\Revenue;
use App\Support\Csv;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 収益管理: sales, payouts and costs of a month (tax-inclusive) on an accrual or cash basis, and the last 12 months. */
class RevenueController extends Controller
{
    public function index(Request $request, Revenue $revenue): View
    {
        [$periods, $period, $basis] = $this->params($request);
        $r = $revenue->forMonth($period, $basis);

        return view('admin.revenue.index', ['portal' => Portal::Admin, 'periods' => $periods, 'period' => $period, 'basis' => $basis, 'r' => $r,
            'history' => collect(array_reverse($periods))->map(fn ($p) => ['period' => $p] + array_intersect_key($revenue->forMonth($p, $basis), array_flip(['sales_total', 'costs_total', 'gross']))),
            'top' => $revenue->topMerchants($period), 'agents' => $revenue->byAgent($r['docs'])->take(20)]);
    }

    public function csv(Request $request, Revenue $revenue): StreamedResponse
    {
        [, $period, $basis] = $this->params($request);
        $r = $revenue->forMonth($period, $basis);
        $month = MonthClose::label($period);

        return Csv::download('revenue-'.str_replace('-', '', $period).($basis === 'cash' ? '-cash' : ''),
            ['対象月', '集計基準', '区分', '種類', '件数', '金額（税込）', '入金済', '未入金', '取消（この月）', '差引'], function ($write) use ($r, $month, $basis) {
                $b = Revenue::BASES[$basis];
                foreach ($r['sales'] as $s) {
                    $write([$month, $b, '売上', $s['label'], $s['count'], $s['billed'], $s['collected'], $s['open'], -$s['canceled'], $s['billed'] - $s['canceled']]);
                }
                foreach ($r['costs'] as $c) {
                    $write([$month, $b, '支払・原価', $c['label'], $c['count'], $c['amount'], '', '', -$c['canceled'], $c['amount'] - $c['canceled']]);
                }
                $write([$month, $b, '差引', '粗利', '', $r['gross'], '', '', '', '']);
            });
    }

    /** 仕訳CSV for accounting software (generic layout until the software is chosen). */
    public function journal(Request $request, Journal $journal): StreamedResponse
    {
        [, $period] = $this->params($request);

        return Csv::download('journal-'.str_replace('-', '', $period), Journal::HEADER, function ($write) use ($journal, $period) {
            foreach ($journal->forMonth($period) as $row) {
                $write($row);
            }
        });
    }

    private function params(Request $request): array
    {
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : ($periods[1] ?? $periods[0]);

        return [$periods, $period, array_key_exists((string) $request->query('basis'), Revenue::BASES) ? $request->query('basis') : 'accrual'];
    }
}
