<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MonthClose;
use App\Services\Agents\Rewards;
use App\Services\Billing\Revenue;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 収益管理: sales, payouts and costs of a month (tax-inclusive, accrual basis), and the last 12 months. */
class RevenueController extends Controller
{
    public function index(Request $request, Revenue $revenue): View
    {
        [$periods, $period] = $this->period($request);

        return view('admin.revenue.index', ['portal' => Portal::Admin, 'periods' => $periods, 'period' => $period, 'r' => $revenue->forMonth($period),
            'history' => collect(array_reverse($periods))->map(fn ($p) => ['period' => $p] + array_intersect_key($revenue->forMonth($p), array_flip(['sales_total', 'costs_total', 'gross'])))]);
    }

    public function csv(Request $request, Revenue $revenue): StreamedResponse
    {
        [, $period] = $this->period($request);
        $r = $revenue->forMonth($period);

        return response()->streamDownload(function () use ($r, $period) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['対象月', '区分', '種類', '件数', '金額（税込）', '入金済', '未入金']);
            foreach ($r['sales'] as $s) {
                fputcsv($out, [MonthClose::label($period), '売上', $s['label'], $s['count'], $s['billed'], $s['collected'], $s['billed'] - $s['collected']]);
            }
            foreach ($r['costs'] as $c) {
                fputcsv($out, [MonthClose::label($period), '支払・原価', $c['label'], '', $c['amount'], '', '']);
            }
            fputcsv($out, [MonthClose::label($period), '差引', '粗利', '', $r['gross'], '', '']);
            fclose($out);
        }, 'revenue-'.str_replace('-', '', $period).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function period(Request $request): array
    {
        $periods = Rewards::periods();

        return [$periods, in_array($request->query('period'), $periods, true) ? $request->query('period') : ($periods[1] ?? $periods[0])];
    }
}
